<?php

declare(strict_types=1);

namespace AiNostra\Verification\Events;

use AiNostra\Verification\Models\Verification;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class VerificationVerified implements ShouldDispatchAfterCommit
{
    public function __construct(
        public Verification $verification,
    ) {}
}
