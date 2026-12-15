<?php

namespace App\Modules\Master\Providers;

use App\Modules\Master\Console\Commands\AturKoneksiDapodikCommand;
use App\Modules\Master\Console\Commands\SinkronDapodikCommand;
use Illuminate\Support\ServiceProvider;

class MasterServiceProvider extends ServiceProvider
{
    /**
     * Memuat migration dan command milik modul Master.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                AturKoneksiDapodikCommand::class,
                SinkronDapodikCommand::class,
            ]);
        }
    }
}
