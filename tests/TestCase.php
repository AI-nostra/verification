<?php

declare(strict_types=1);

namespace AiNostra\Verification\Tests;

use AiNostra\Verification\VerificationServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [VerificationServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        (require __DIR__.'/../database/migrations/create_verifications_table.php')->up();

        Schema::create('passports', function (Blueprint $table): void {
            $table->id();
            $table->string('number');
        });

        Schema::create('applicants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
        });
    }
}
