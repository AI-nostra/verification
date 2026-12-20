<?php

declare(strict_types=1);

namespace AiNostra\Verification;

use AiNostra\Verification\Contracts\AutomaticVerificationMethod;
use AiNostra\Verification\Contracts\VerifiableAdapter;
use AiNostra\Verification\Contracts\VerificationMethod;
use AiNostra\Verification\Events\VerificationExpired;
use AiNostra\Verification\Events\VerificationRejected;
use AiNostra\Verification\Events\VerificationRequested;
use AiNostra\Verification\Events\VerificationVerified;
use AiNostra\Verification\Exceptions\VerificationException;
use AiNostra\Verification\Methods\NamedMethod;
use AiNostra\Verification\Models\Verification;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Records verifications of any Eloquent model. Behind the Verifications facade.
 *
 *     $check = Verifications::request($document, 'manual_review', requestedBy: 'clerk-3');
 *     Verifications::approve($check, verifiedBy: 'supervisor-1', validUntil: now()->addYear());
 *     Verifications::status($document);       // VerificationStatus::Verified
 */
final class Verifier
{
    /** @var array<string, VerificationMethod> */
    private array $methods = [];

    /** @var array<class-string<Model>, VerifiableAdapter|null> */
    private array $verifiables = [];

    public function __construct(
        private readonly Container $container,
    ) {
        foreach ([
            'manual_review' => 'Manual review',
            'document_check' => 'Document check',
            'registry_lookup' => 'Registry lookup',
            'mrz_check' => 'Machine-readable zone check',
            'otp' => 'One-time password',
            'video_call' => 'Video call',
        ] as $code => $label) {
            $this->registerMethod(new NamedMethod($code, $label));
        }
    }

    public function registerMethod(VerificationMethod $method): self
    {
        $this->methods[$method->code()] = $method;

        return $this;
    }

    public function method(string $code): VerificationMethod
    {
        return $this->methods[$code] ?? throw VerificationException::unknownMethod($code);
    }

    /**
     * @return array<string, VerificationMethod>
     */
    public function methods(): array
    {
        return $this->methods;
    }

    /**
     * Declares a model as verifiable: adds a `verifications` relation to it at runtime and
     * stores an optional adapter. The model itself needs no change.
     *
     * @param  class-string<Model>  $model
     */
    public function verifiable(string $model, ?VerifiableAdapter $adapter = null): self
    {
        $this->verifiables[$model] = $adapter;

        $model::resolveRelationUsing('verifications', static fn (Model $subject): MorphMany => $subject
            ->morphMany(Verification::class, 'verifiable')
            ->latest('id'));

        return $this;
    }

    public function adapterFor(Model $subject): ?VerifiableAdapter
    {
        return $this->verifiables[$subject::class] ?? null;
    }

    /**
     * Opens a check that a person will decide (the review queue).
     *
     * @param  array<string, mixed>  $evidence
     */
    public function request(Model $subject, string $method, ?string $aspect = null, ?string $requestedBy = null, array $evidence = []): Verification
    {
        $verification = $this->create($subject, $method, $aspect, VerificationStatus::Pending, [
            'requested_by' => $requestedBy,
            'evidence' => $evidence === [] ? null : $evidence,
        ]);

        $this->dispatch(new VerificationRequested($verification));

        return $verification;
    }

    /**
     * Concludes a pending check as verified.
     *
     * @param  array<string, mixed>  $evidence  merged into the evidence recorded so far
     */
    public function approve(Verification $verification, string $verifiedBy, ?DateTimeInterface $validUntil = null, array $evidence = []): Verification
    {
        $this->ensurePending($verification);

        $verification->fill([
            'status' => VerificationStatus::Verified,
            'verified_by' => $verifiedBy,
            'checked_at' => CarbonImmutable::now(),
            'valid_until' => $validUntil,
            'evidence' => self::mergeEvidence($verification, $evidence),
        ])->save();

        $this->dispatch(new VerificationVerified($verification));

        return $verification;
    }

    /**
     * Concludes a pending check as rejected.
     *
     * @param  array<string, mixed>  $evidence
     */
    public function reject(Verification $verification, string $verifiedBy, string $reason, array $evidence = []): Verification
    {
        $this->ensurePending($verification);

        $verification->fill([
            'status' => VerificationStatus::Rejected,
            'verified_by' => $verifiedBy,
            'checked_at' => CarbonImmutable::now(),
            'rejection_reason' => $reason,
            'evidence' => self::mergeEvidence($verification, $evidence),
        ])->save();

        $this->dispatch(new VerificationRejected($verification));

        return $verification;
    }

    /**
     * Records a check that was already decided elsewhere (for example on paper).
     *
     * @param  array<string, mixed>  $evidence
     */
    public function record(
        Model $subject,
        string $method,
        VerificationStatus $status,
        string $verifiedBy,
        ?string $aspect = null,
        ?DateTimeInterface $checkedAt = null,
        ?DateTimeInterface $validUntil = null,
        ?string $reason = null,
        array $evidence = [],
    ): Verification {
        if ($status === VerificationStatus::Pending) {
            return $this->request($subject, $method, $aspect, $verifiedBy, $evidence);
        }

        if ($status === VerificationStatus::Rejected && $reason === null) {
            throw VerificationException::reasonRequired();
        }

        $verification = $this->create($subject, $method, $aspect, $status, [
            'verified_by' => $verifiedBy,
            'checked_at' => $checkedAt ?? CarbonImmutable::now(),
            'valid_until' => $validUntil,
            'rejection_reason' => $reason,
            'evidence' => $evidence === [] ? null : $evidence,
        ]);

        $this->dispatchOutcome($verification);

        return $verification;
    }

    /**
     * Runs an automatic method and records its result. A pending result lands in the
     * review queue with the method's evidence attached.
     *
     * @param  array<string, mixed>  $context
     */
    public function run(Model $subject, string $method, ?string $aspect = null, array $context = []): Verification
    {
        $implementation = $this->method($method);

        if (! $implementation instanceof AutomaticVerificationMethod) {
            throw VerificationException::notAutomatic($method);
        }

        $result = $implementation->check($subject, $aspect, $context);
        $verifiedBy = 'method:'.$method;

        return match ($result->status) {
            VerificationStatus::Pending => $this->request($subject, $method, $aspect, $verifiedBy, $result->evidence),
            VerificationStatus::Rejected => $this->record($subject, $method, VerificationStatus::Rejected, $verifiedBy, $aspect, reason: $result->reason ?? 'Rejected by '.$method, evidence: $result->evidence),
            default => $this->record($subject, $method, VerificationStatus::Verified, $verifiedBy, $aspect, validUntil: $result->validUntil, evidence: $result->evidence),
        };
    }

    /**
     * The latest check of $subject (for $aspect, or for the subject as a whole).
     */
    public function latest(Model $subject, ?string $aspect = null): ?Verification
    {
        return Verification::query()->for($subject, $aspect)->latest('id')->first();
    }

    /**
     * The latest concluded check, ignoring checks still pending.
     */
    public function latestDecided(Model $subject, ?string $aspect = null): ?Verification
    {
        return Verification::query()->for($subject, $aspect)
            ->where('status', '!=', VerificationStatus::Pending->value)
            ->latest('id')
            ->first();
    }

    /**
     * Current status with expiry applied; null when never checked.
     */
    public function status(Model $subject, ?string $aspect = null): ?VerificationStatus
    {
        return $this->latest($subject, $aspect)?->effectiveStatus();
    }

    /**
     * True when the latest decided check is a verification that has not expired. A new
     * pending check does not take away a valid earlier result.
     */
    public function isVerified(Model $subject, ?string $aspect = null): bool
    {
        return $this->latestDecided($subject, $aspect)?->isVerified() ?? false;
    }

    /**
     * Every check of $subject, newest first: of all aspects, or only of $aspect.
     *
     * @return Collection<int, Verification>
     */
    public function history(Model $subject, ?string $aspect = null): Collection
    {
        return Verification::query()
            ->where('verifiable_type', $subject->getMorphClass())
            ->where('verifiable_id', (string) $subject->getKey())
            ->when($aspect !== null, fn ($q) => $q->where('aspect', $aspect))
            ->latest('id')
            ->get();
    }

    /**
     * Marks verified results past their validity as expired. Returns how many changed.
     */
    public function expireDue(?CarbonImmutable $now = null): int
    {
        $count = 0;

        Verification::query()->dueToExpire($now)->eachById(function (Verification $verification) use (&$count): void {
            $verification->update(['status' => VerificationStatus::Expired]);
            $this->dispatch(new VerificationExpired($verification));
            $count++;
        });

        return $count;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(Model $subject, string $method, ?string $aspect, VerificationStatus $status, array $attributes): Verification
    {
        $this->method($method);

        if (! $subject->exists) {
            throw VerificationException::unsavedSubject($subject::class);
        }

        $adapter = $this->adapterFor($subject);

        if ($aspect !== null && $adapter !== null && $adapter->aspects($subject) !== [] && ! in_array($aspect, $adapter->aspects($subject), true)) {
            throw VerificationException::unknownAspect($subject::class, $aspect);
        }

        return Verification::query()->create([
            'verifiable_type' => $subject->getMorphClass(),
            'verifiable_id' => (string) $subject->getKey(),
            'aspect' => $aspect,
            'status' => $status,
            'method' => $method,
            ...$attributes,
        ]);
    }

    private function ensurePending(Verification $verification): void
    {
        if ($verification->status !== VerificationStatus::Pending) {
            throw VerificationException::alreadyDecided($verification->id, $verification->status);
        }
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array<string, mixed>|null
     */
    private static function mergeEvidence(Verification $verification, array $evidence): ?array
    {
        $merged = array_merge($verification->evidence ?? [], $evidence);

        return $merged === [] ? null : $merged;
    }

    private function dispatchOutcome(Verification $verification): void
    {
        $this->dispatch(match ($verification->status) {
            VerificationStatus::Rejected => new VerificationRejected($verification),
            VerificationStatus::Expired => new VerificationExpired($verification),
            default => new VerificationVerified($verification),
        });
    }

    private function dispatch(object $event): void
    {
        $this->container->make(Dispatcher::class)->dispatch($event);
    }
}
