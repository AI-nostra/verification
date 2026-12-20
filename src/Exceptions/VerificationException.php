<?php

declare(strict_types=1);

namespace AiNostra\Verification\Exceptions;

use AiNostra\Verification\VerificationStatus;
use LogicException;

final class VerificationException extends LogicException
{
    public static function unknownMethod(string $code): self
    {
        return new self(sprintf('Unknown verification method "%s". Register it with Verifications::registerMethod().', $code));
    }

    public static function notAutomatic(string $code): self
    {
        return new self(sprintf('The verification method "%s" cannot run automatically.', $code));
    }

    public static function alreadyDecided(int $id, VerificationStatus $status): self
    {
        return new self(sprintf('Verification %d is already %s; open a new check instead.', $id, $status->value));
    }

    public static function reasonRequired(): self
    {
        return new self('A rejected verification needs a reason.');
    }

    public static function unsavedSubject(string $class): self
    {
        return new self(sprintf('Save the %s before verifying it.', $class));
    }

    public static function unknownAspect(string $class, string $aspect): self
    {
        return new self(sprintf('"%s" is not a verifiable aspect of %s.', $aspect, $class));
    }
}
