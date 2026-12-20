<?php

declare(strict_types=1);

use AiNostra\Verification\Events\VerificationExpired;
use AiNostra\Verification\Events\VerificationRejected;
use AiNostra\Verification\Events\VerificationRequested;
use AiNostra\Verification\Events\VerificationVerified;
use AiNostra\Verification\Exceptions\VerificationException;
use AiNostra\Verification\Facades\Verifications;
use AiNostra\Verification\Models\Verification;
use AiNostra\Verification\Tests\Fixtures\Applicant;
use AiNostra\Verification\Tests\Fixtures\ApplicantAdapter;
use AiNostra\Verification\Tests\Fixtures\FakeRegistry;
use AiNostra\Verification\Tests\Fixtures\Passport;
use AiNostra\Verification\VerificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

function passport(string $number = 'GE1234567'): Passport
{
    return Passport::query()->create(['number' => $number]);
}

describe('manual review', function (): void {
    it('opens a pending check in the review queue', function (): void {
        Event::fake([VerificationRequested::class]);
        $passport = passport();

        $check = Verifications::request($passport, 'manual_review', requestedBy: 'clerk-3', evidence: ['scan' => 'p1.jpg']);

        expect($check->status)->toBe(VerificationStatus::Pending)
            ->and($check->requested_by)->toBe('clerk-3')
            ->and($check->verifiable->is($passport))->toBeTrue()
            ->and(Verification::query()->awaitingReview()->pluck('id')->all())->toBe([$check->id])
            ->and(Verifications::status($passport))->toBe(VerificationStatus::Pending);

        Event::assertDispatched(VerificationRequested::class);
    });

    it('approves a pending check', function (): void {
        Event::fake([VerificationVerified::class]);
        $passport = passport();
        $check = Verifications::request($passport, 'manual_review', evidence: ['scan' => 'p1.jpg']);

        Verifications::approve($check, 'supervisor-1', CarbonImmutable::now()->addYear(), ['note' => 'matches']);

        expect($check->fresh()?->status)->toBe(VerificationStatus::Verified)
            ->and($check->verified_by)->toBe('supervisor-1')
            ->and($check->checked_at)->not->toBeNull()
            ->and($check->evidence)->toBe(['scan' => 'p1.jpg', 'note' => 'matches'])
            ->and(Verifications::isVerified($passport))->toBeTrue()
            ->and(Verification::query()->awaitingReview()->count())->toBe(0);

        Event::assertDispatched(VerificationVerified::class);
    });

    it('rejects a pending check with a reason', function (): void {
        Event::fake([VerificationRejected::class]);
        $passport = passport();
        $check = Verifications::request($passport, 'manual_review');

        Verifications::reject($check, 'supervisor-1', 'Photo does not match');

        expect(Verifications::status($passport))->toBe(VerificationStatus::Rejected)
            ->and($check->rejection_reason)->toBe('Photo does not match')
            ->and(Verifications::isVerified($passport))->toBeFalse();

        Event::assertDispatched(VerificationRejected::class);
    });

    it('does not decide a check twice', function (): void {
        $check = Verifications::request(passport(), 'manual_review');
        Verifications::approve($check, 'a');

        Verifications::reject($check, 'b', 'changed my mind');
    })->throws(VerificationException::class, 'already verified');

    it('filters the review queue by method, oldest first', function (): void {
        $a = Verifications::request(passport('A1'), 'manual_review');
        $b = Verifications::request(passport('B1'), 'video_call');
        $c = Verifications::request(passport('C1'), 'manual_review');

        expect(Verification::query()->awaitingReview('manual_review')->pluck('id')->all())->toBe([$a->id, $c->id])
            ->and(Verification::query()->awaitingReview()->pluck('id')->all())->toBe([$a->id, $b->id, $c->id]);
    });
});

describe('history and status', function (): void {
    it('keeps every check and reports the latest', function (): void {
        $passport = passport();
        Verifications::record($passport, 'document_check', VerificationStatus::Rejected, 'clerk-1', reason: 'blurry scan');
        Verifications::record($passport, 'document_check', VerificationStatus::Verified, 'clerk-2');

        expect(Verifications::history($passport))->toHaveCount(2)
            ->and(Verifications::latest($passport)?->verified_by)->toBe('clerk-2')
            ->and(Verifications::status($passport))->toBe(VerificationStatus::Verified);
    });

    it('keeps an earlier verification valid while a new check is pending', function (): void {
        $passport = passport();
        Verifications::record($passport, 'document_check', VerificationStatus::Verified, 'clerk-2');
        Verifications::request($passport, 'manual_review');

        expect(Verifications::status($passport))->toBe(VerificationStatus::Pending)
            ->and(Verifications::isVerified($passport))->toBeTrue();
    });

    it('returns null for a subject never checked', function (): void {
        expect(Verifications::status(passport()))->toBeNull()
            ->and(Verifications::isVerified(passport()))->toBeFalse();
    });

    it('requires a reason to record a rejection', function (): void {
        Verifications::record(passport(), 'document_check', VerificationStatus::Rejected, 'clerk-1');
    })->throws(VerificationException::class, 'needs a reason');

    it('works with UUID keys and separates aspects', function (): void {
        $applicant = Applicant::query()->create(['name' => 'Nino']);

        Verifications::record($applicant, 'video_call', VerificationStatus::Verified, 'agent-5', aspect: 'identity');
        Verifications::record($applicant, 'document_check', VerificationStatus::Rejected, 'agent-5', aspect: 'address', reason: 'old utility bill');

        expect(Verifications::isVerified($applicant, 'identity'))->toBeTrue()
            ->and(Verifications::isVerified($applicant, 'address'))->toBeFalse()
            ->and(Verifications::status($applicant))->toBeNull() // the whole subject was never checked
            ->and(Verifications::history($applicant))->toHaveCount(2)
            ->and(Verifications::history($applicant, 'address'))->toHaveCount(1);
    });
});

describe('expiry', function (): void {
    it('treats a verification past its validity as expired', function (): void {
        $passport = passport();
        Verifications::record($passport, 'document_check', VerificationStatus::Verified, 'clerk', validUntil: CarbonImmutable::parse('2026-01-01'));

        CarbonImmutable::setTestNow('2026-06-01');

        expect(Verifications::status($passport))->toBe(VerificationStatus::Expired)
            ->and(Verifications::isVerified($passport))->toBeFalse();

        CarbonImmutable::setTestNow();
    });

    it('marks due verifications as expired with the command', function (): void {
        Event::fake([VerificationExpired::class]);
        $passport = passport();
        Verifications::record($passport, 'document_check', VerificationStatus::Verified, 'clerk', validUntil: CarbonImmutable::now()->subDay());
        Verifications::record(passport('B2'), 'document_check', VerificationStatus::Verified, 'clerk', validUntil: CarbonImmutable::now()->addDay());

        expect(Artisan::call('verification:expire'))->toBe(0)
            ->and(Verifications::latest($passport)?->status)->toBe(VerificationStatus::Expired)
            ->and(Verification::query()->where('status', 'expired')->count())->toBe(1);

        Event::assertDispatchedTimes(VerificationExpired::class, 1);
    });
});

describe('methods', function (): void {
    it('ships the common methods', function (): void {
        expect(array_keys(Verifications::methods()))->toContain('manual_review', 'registry_lookup', 'mrz_check', 'otp', 'video_call')
            ->and(Verifications::method('mrz_check')->label())->toBe('Machine-readable zone check');
    });

    it('refuses unknown methods', function (): void {
        Verifications::request(passport(), 'telepathy');
    })->throws(VerificationException::class, 'Unknown verification method');

    it('runs automatic methods and records their result', function (): void {
        Verifications::registerMethod(new FakeRegistry);

        $ok = Verifications::run(passport('GE1'), 'fake_registry');
        $unknown = Verifications::run(passport('X99'), 'fake_registry');
        $unsure = Verifications::run(passport('?42'), 'fake_registry');

        expect($ok->status)->toBe(VerificationStatus::Verified)
            ->and($ok->verified_by)->toBe('method:fake_registry')
            ->and($ok->evidence)->toBe(['registry_id' => 'R-GE1'])
            ->and($ok->valid_until)->not->toBeNull()
            ->and($unknown->status)->toBe(VerificationStatus::Rejected)
            ->and($unknown->rejection_reason)->toBe('Not found in the registry')
            ->and($unsure->status)->toBe(VerificationStatus::Pending)
            ->and(Verification::query()->awaitingReview()->pluck('id')->all())->toBe([$unsure->id]);
    });

    it('refuses to run a manual method', function (): void {
        Verifications::run(passport(), 'manual_review');
    })->throws(VerificationException::class, 'cannot run automatically');
});

describe('verifiable models', function (): void {
    it('adds a verifications relation without touching the model', function (): void {
        Verifications::verifiable(Passport::class);
        $passport = passport();
        Verifications::request($passport, 'manual_review');
        Verifications::request($passport, 'otp');

        expect($passport->verifications()->count())->toBe(2)
            ->and($passport->verifications()->first()?->method)->toBe('otp');
    });

    it('uses an adapter to label subjects and check aspects', function (): void {
        Verifications::verifiable(Applicant::class, new ApplicantAdapter);
        $applicant = Applicant::query()->create(['name' => 'Nino']);

        expect(Verifications::adapterFor($applicant)?->label($applicant))->toBe('Applicant Nino')
            ->and(fn () => Verifications::request($applicant, 'manual_review', aspect: 'income'))
            ->toThrow(VerificationException::class, 'not a verifiable aspect');
    });

    it('refuses unsaved subjects', function (): void {
        Verifications::request(new Passport(['number' => 'N1']), 'manual_review');
    })->throws(VerificationException::class, 'Save the');
});
