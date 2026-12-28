<?php

namespace App\Console\Commands;

use App\Services\CheckInService;
use Illuminate\Console\Command;

class ProcessForfeits extends Command
{
    protected $signature = 'tourneyforge:process-forfeits';
    protected $description = 'Forfeit matches whose check-in deadline has passed';

    public function handle(CheckInService $service): int
    {
        $count = $service->processExpired();
        $this->info("Processed {$count} expired match(es).");

        return self::SUCCESS;
    }
}