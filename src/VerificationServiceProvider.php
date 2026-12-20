<?php

declare(strict_types=1);

namespace AiNostra\Verification;

use AiNostra\Verification\Console\ExpireCommand;
use Illuminate\Support\ServiceProvider;

final class VerificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Verifier::class);
    }

    public function boot(): void
    {
        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'verification-migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireCommand::class]);
        }
    }
}
