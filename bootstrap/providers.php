<?php

use App\Modules\Admin\Providers\AdminServiceProvider;
use App\Modules\Home\Providers\HomeServiceProvider;
use App\Modules\Master\Providers\MasterServiceProvider;
use App\Modules\Saya\Providers\SayaServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AdminServiceProvider::class,
    HomeServiceProvider::class,
    MasterServiceProvider::class,
    SayaServiceProvider::class,
    AppServiceProvider::class,
];
