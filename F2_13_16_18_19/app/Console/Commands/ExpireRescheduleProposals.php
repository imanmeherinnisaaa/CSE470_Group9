<?php

namespace App\Console\Commands;

use App\Services\RescheduleService;
use Illuminate\Console\Command;

class ExpireRescheduleProposals extends Command
{
    protected $signature = 'reschedule:expire';

    protected $description = 'Expire unanswered reschedule proposals so the original match time stands';

    public function handle(RescheduleService $service): int
    {
        $this->info('Expired ' . $service->expireOverdue() . ' reschedule proposal(s).');

        return self::SUCCESS;
    }
}
