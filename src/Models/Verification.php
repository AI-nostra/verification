<?php

declare(strict_types=1);

namespace AiNostra\Verification\Models;

use AiNostra\Verification\VerificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One check of one subject: what was checked (verifiable + aspect), how (method), by whom,
 * when, until when the result counts, and the outcome. The latest record per subject and
 * aspect gives the current status.
 *
 * @property int $id
 * @property string $verifiable_type
 * @property string $verifiable_id
 * @property string|null $aspect
 * @property VerificationStatus $status
 * @property string $method
 * @property string|null $requested_by
 * @property string|null $verified_by
 * @property CarbonImmutable|null $checked_at
 * @property CarbonImmutable|null $valid_until
 * @property array<string, mixed>|null $evidence
 * @property string|null $rejection_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Model $verifiable
 */
final class Verification extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => VerificationStatus::class,
            'checked_at' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'evidence' => 'array',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function verifiable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The status with expiry applied: a verified result past valid_until counts as expired.
     */
    public function effectiveStatus(?CarbonImmutable $now = null): VerificationStatus
    {
        $now ??= CarbonImmutable::now();

        if ($this->status === VerificationStatus::Verified && $this->valid_until !== null && $this->valid_until->lessThan($now)) {
            return VerificationStatus::Expired;
        }

        return $this->status;
    }

    public function isVerified(?CarbonImmutable $now = null): bool
    {
        return $this->effectiveStatus($now) === VerificationStatus::Verified;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeFor(Builder $query, Model $subject, ?string $aspect = null): void
    {
        $query->where('verifiable_type', $subject->getMorphClass())
            ->where('verifiable_id', (string) $subject->getKey())
            ->when($aspect !== null, fn (Builder $q) => $q->where('aspect', $aspect), fn (Builder $q) => $q->whereNull('aspect'));
    }

    /**
     * The review queue: pending checks, oldest first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingReview(Builder $query, ?string $method = null): void
    {
        $query->where('status', VerificationStatus::Pending->value)
            ->when($method !== null, fn (Builder $q) => $q->where('method', $method))
            ->oldest('created_at')
            ->oldest('id');
    }

    /**
     * Verified results whose validity ended before $now but are not marked expired yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDueToExpire(Builder $query, ?CarbonImmutable $now = null): void
    {
        $query->where('status', VerificationStatus::Verified->value)
            ->whereNotNull('valid_until')
            ->where('valid_until', '<', ($now ?? CarbonImmutable::now())->toDateTimeString());
    }
}
