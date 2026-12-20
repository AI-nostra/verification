# ai-nostra/verification

Record who checked something, how, when and with what result, for any Eloquent model:
documents, identifiers, addresses, phone numbers, companies. The model needs no interface or
trait. A subject keeps its full verification history, and the latest record gives the
current status.

> **Read-only repository.** This is a split of the [AI-nostra/ecosystem](https://github.com/AI-nostra/ecosystem)
> monorepo. Please open issues and pull requests there.

## Installation

```bash
composer require ai-nostra/verification
php artisan vendor:publish --tag=verification-migrations
php artisan migrate
```

Requires PHP 8.4+ and Laravel 13.

## Recording checks

```php
use AiNostra\Verification\Facades\Verifications;
use AiNostra\Verification\VerificationStatus;

// A person decides: the check waits in the review queue
$check = Verifications::request($passport, 'manual_review', requestedBy: 'clerk-3', evidence: ['scan' => 'p1.jpg']);
Verifications::approve($check, verifiedBy: 'supervisor-1', validUntil: now()->addYear());
Verifications::reject($check, verifiedBy: 'supervisor-1', reason: 'Photo does not match');

// Already decided elsewhere
Verifications::record($passport, 'document_check', VerificationStatus::Verified, verifiedBy: 'clerk-2');

// Separate aspects of one subject
Verifications::record($applicant, 'video_call', VerificationStatus::Verified, 'agent-5', aspect: 'identity');
```

## Reading status

```php
Verifications::status($passport);              // Pending, Verified, Rejected, Expired, or null if never checked
Verifications::isVerified($passport);          // latest decided check is a verification still valid
Verifications::isVerified($applicant, 'identity');
Verifications::latest($passport);              // Verification model
Verifications::history($passport);             // every check, newest first

Verification::awaitingReview()->get();         // the review queue, oldest first
Verification::awaitingReview('video_call')->get();
```

A verified result with `valid_until` in the past counts as **expired**. Schedule
`php artisan verification:expire` to also store that status and dispatch `VerificationExpired`.

A new pending check doesn't take away a valid earlier result: `status()` says `Pending`, while
`isVerified()` stays true until the new check is rejected.

## Methods

Built in: `manual_review`, `document_check`, `registry_lookup`, `mrz_check`, `otp` and
`video_call`. Add your own; an automatic method decides by itself:

```php
final class CivilRegistryLookup implements AutomaticVerificationMethod
{
    public function code(): string { return 'civil_registry'; }
    public function label(): string { return 'Civil registry lookup'; }

    public function check(Model $subject, ?string $aspect, array $context = []): MethodResult
    {
        return $found
            ? MethodResult::verified(['registry_id' => $id], validUntil: now()->addYear())
            : MethodResult::pending(['note' => 'registry unavailable']);  // hand over to a person
    }
}

Verifications::registerMethod(new CivilRegistryLookup);
Verifications::run($person, 'civil_registry');
```

## Verifiable models and adapters

```php
Verifications::verifiable(Passport::class);                       // adds $passport->verifications()
Verifications::verifiable(Person::class, new PersonVerifiable);   // with an adapter
```

An adapter (`VerifiableAdapter`) gives review screens a label and lists the aspects that can
be verified on the model. Bridge packages usually register it, so neither package knows the other.

## Events

`VerificationRequested`, `VerificationVerified`, `VerificationRejected` and
`VerificationExpired`, dispatched after commit.

## License

MIT. See [LICENSE](LICENSE).
