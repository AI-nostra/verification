<?php

declare(strict_types=1);

namespace AiNostra\Verification;

use DateTimeInterface;

/**
 * What an automatic method concluded.
 */
final readonly class MethodResult
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    private function __construct(
        public VerificationStatus $status,
        public array $evidence = [],
        public ?DateTimeInterface $validUntil = null,
        public ?string $reason = null,
    ) {}

    /**
     * @param  array<string, mixed>  $evidence
     */
    public static function verified(array $evidence = [], ?DateTimeInterface $validUntil = null): self
    {
        return new self(VerificationStatus::Verified, $evidence, $validUntil);
    }

    /**
     * @param  array<string, mixed>  $evidence
     */
    public static function rejected(string $reason, array $evidence = []): self
    {
        return new self(VerificationStatus::Rejected, $evidence, reason: $reason);
    }

    /**
     * The method could not decide; a person reviews it.
     *
     * @param  array<string, mixed>  $evidence
     */
    public static function pending(array $evidence = []): self
    {
        return new self(VerificationStatus::Pending, $evidence);
    }
}
