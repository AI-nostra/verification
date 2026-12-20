<?php

declare(strict_types=1);

namespace AiNostra\Verification\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Optional description of a verifiable model, registered from outside the model (usually
 * by a bridge package), so the model needs no interface from this package.
 */
interface VerifiableAdapter
{
    /** Human-readable name of the subject, for review screens. */
    public function label(Model $subject): string;

    /**
     * What can be verified on this subject, e.g. ["identity", "address"]. Empty means the
     * subject is verified as a whole.
     *
     * @return list<string>
     */
    public function aspects(Model $subject): array;
}
