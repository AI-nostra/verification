<?php

declare(strict_types=1);

namespace AiNostra\Verification\Contracts;

use AiNostra\Verification\MethodResult;
use Illuminate\Database\Eloquent\Model;

/**
 * A method that decides by itself, run with Verifications::run(). Return a MethodResult;
 * MethodResult::pending() hands the check over to a person.
 */
interface AutomaticVerificationMethod extends VerificationMethod
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function check(Model $subject, ?string $aspect, array $context = []): MethodResult;
}
