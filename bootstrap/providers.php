<?php

use App\Modules\Master\Providers\MasterServiceProvider;
use App\Modules\Saya\Providers\SayaServiceProvider;
use App\Providers\AppServiceProvider;

return [
    MasterServiceProvider::class,
    SayaServiceProvider::class,
    AppServiceProvider::class,
];
