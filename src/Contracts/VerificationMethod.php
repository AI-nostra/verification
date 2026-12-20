<?php

declare(strict_types=1);

namespace AiNostra\Verification\Contracts;

/**
 * A way of verifying something: manual review, a registry lookup, an MRZ check, an OTP.
 * Register methods with Verifications::registerMethod(). Methods that can decide on their
 * own also implement AutomaticVerificationMethod.
 */
interface VerificationMethod
{
    /** Stable code stored with each verification, e.g. "registry_lookup". */
    public function code(): string;

    public function label(): string;
}
