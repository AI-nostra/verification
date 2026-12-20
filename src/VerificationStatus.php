<?php

declare(strict_types=1);

namespace AiNostra\Verification;

enum VerificationStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Expired = 'expired';

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }
}
