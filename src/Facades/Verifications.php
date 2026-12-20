<?php

declare(strict_types=1);

namespace AiNostra\Verification\Facades;

use AiNostra\Verification\Verifier;
use Illuminate\Support\Facades\Facade;

/**
 * @method static Verifier registerMethod(\AiNostra\Verification\Contracts\VerificationMethod $method)
 * @method static \AiNostra\Verification\Contracts\VerificationMethod method(string $code)
 * @method static array<string, \AiNostra\Verification\Contracts\VerificationMethod> methods()
 * @method static Verifier verifiable(class-string<\Illuminate\Database\Eloquent\Model> $model, ?\AiNostra\Verification\Contracts\VerifiableAdapter $adapter = null)
 * @method static \AiNostra\Verification\Contracts\VerifiableAdapter|null adapterFor(\Illuminate\Database\Eloquent\Model $subject)
 * @method static \AiNostra\Verification\Models\Verification request(\Illuminate\Database\Eloquent\Model $subject, string $method, ?string $aspect = null, ?string $requestedBy = null, array<string, mixed> $evidence = [])
 * @method static \AiNostra\Verification\Models\Verification approve(\AiNostra\Verification\Models\Verification $verification, string $verifiedBy, ?\DateTimeInterface $validUntil = null, array<string, mixed> $evidence = [])
 * @method static \AiNostra\Verification\Models\Verification reject(\AiNostra\Verification\Models\Verification $verification, string $verifiedBy, string $reason, array<string, mixed> $evidence = [])
 * @method static \AiNostra\Verification\Models\Verification record(\Illuminate\Database\Eloquent\Model $subject, string $method, \AiNostra\Verification\VerificationStatus $status, string $verifiedBy, ?string $aspect = null, ?\DateTimeInterface $checkedAt = null, ?\DateTimeInterface $validUntil = null, ?string $reason = null, array<string, mixed> $evidence = [])
 * @method static \AiNostra\Verification\Models\Verification run(\Illuminate\Database\Eloquent\Model $subject, string $method, ?string $aspect = null, array<string, mixed> $context = [])
 * @method static \AiNostra\Verification\Models\Verification|null latest(\Illuminate\Database\Eloquent\Model $subject, ?string $aspect = null)
 * @method static \AiNostra\Verification\Models\Verification|null latestDecided(\Illuminate\Database\Eloquent\Model $subject, ?string $aspect = null)
 * @method static \AiNostra\Verification\VerificationStatus|null status(\Illuminate\Database\Eloquent\Model $subject, ?string $aspect = null)
 * @method static bool isVerified(\Illuminate\Database\Eloquent\Model $subject, ?string $aspect = null)
 * @method static \Illuminate\Database\Eloquent\Collection<int, \AiNostra\Verification\Models\Verification> history(\Illuminate\Database\Eloquent\Model $subject, ?string $aspect = null)
 * @method static int expireDue(?\Carbon\CarbonImmutable $now = null)
 *
 * @see Verifier
 */
final class Verifications extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Verifier::class;
    }
}
