<?php

namespace App\Console\Commands;

use App\Services\Cooperative\DuesGenerationService;
use Illuminate\Console\Command;

class FailOverdueCooperativeDues extends Command
{
    protected $signature = 'cooperative:fail-overdue-dues';

    protected $description = 'Mark unpaid or partial monthly mandatory dues past their due date as FAILED.';

    public function handle(DuesGenerationService $service): int
    {
        $updated = $service->markOverdueWajibAsFailed();

        $this->info("Marked {$updated} overdue mandatory dues invoices as FAILED.");

        return self::SUCCESS;
    }
}
