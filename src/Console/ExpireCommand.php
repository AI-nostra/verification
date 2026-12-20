<?php

declare(strict_types=1);

namespace AiNostra\Verification\Console;

use AiNostra\Verification\Verifier;
use Illuminate\Console\Command;

final class ExpireCommand extends Command
{
    protected $signature = 'verification:expire';

    protected $description = 'Mark verified results past their validity as expired';

    public function handle(Verifier $verifier): int
    {
        $count = $verifier->expireDue();

        $this->components->info("Expired {$count} verification(s).");

        return self::SUCCESS;
    }
}
