<?php

declare(strict_types=1);

namespace AiNostra\Verification\Methods;

use AiNostra\Verification\Contracts\VerificationMethod;

/**
 * A method decided by people, identified by code and label. The built-in methods are
 * manual_review, document_check, registry_lookup, mrz_check, otp and video_call.
 */
final readonly class NamedMethod implements VerificationMethod
{
    public function __construct(
        private string $code,
        private string $label,
    ) {}

    public function code(): string
    {
        return $this->code;
    }

    public function label(): string
    {
        return $this->label;
    }
}
