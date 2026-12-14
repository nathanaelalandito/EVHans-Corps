<?php

namespace App\Console\Commands;

use App\Services\StationAutoActivationService;
use Illuminate\Console\Command;

class ActivateReadyStations extends Command
{
    protected $signature = 'stations:activate-ready';

    protected $description = 'Aktifkan station yang prasyarat operasionalnya sudah terpenuhi';

    public function handle(StationAutoActivationService $service): int
    {
        $count = $service->activateReadyStations();
        $this->info("{$count} station diaktifkan.");

        return self::SUCCESS;
    }
}
