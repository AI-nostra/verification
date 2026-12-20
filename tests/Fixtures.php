<?php

declare(strict_types=1);

namespace AiNostra\Verification\Tests\Fixtures;

use AiNostra\Verification\Contracts\AutomaticVerificationMethod;
use AiNostra\Verification\Contracts\VerifiableAdapter;
use AiNostra\Verification\MethodResult;
use AiNostra\Verification\Models\Verification;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $id
 * @property string $number
 *
 * @method MorphMany<Verification, $this> verifications() added by Verifications::verifiable()
 */
final class Passport extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}

/**
 * @property string $id
 * @property string $name
 */
final class Applicant extends Model
{
    use HasUuids;

    protected $guarded = [];

    public $timestamps = false;
}

final class ApplicantAdapter implements VerifiableAdapter
{
    public function label(Model $subject): string
    {
        return 'Applicant '.$subject->getAttribute('name');
    }

    public function aspects(Model $subject): array
    {
        return ['identity', 'address'];
    }
}

/**
 * Pretends to ask a passport registry: numbers starting with "X" are unknown, numbers
 * starting with "?" need a person.
 */
final class FakeRegistry implements AutomaticVerificationMethod
{
    public function code(): string
    {
        return 'fake_registry';
    }

    public function label(): string
    {
        return 'Fake passport registry';
    }

    public function check(Model $subject, ?string $aspect, array $context = []): MethodResult
    {
        $number = (string) $subject->getAttribute('number');

        return match ($number[0] ?? '') {
            'X' => MethodResult::rejected('Not found in the registry', ['number' => $number]),
            '?' => MethodResult::pending(['note' => 'registry timeout']),
            default => MethodResult::verified(['registry_id' => 'R-'.$number], now()->addYear()->toImmutable()),
        };
    }
}
