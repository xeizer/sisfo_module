<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domain Utama
    |--------------------------------------------------------------------------
    |
    | Home berada di domain ini, modul lain di subdomainnya
    | (misalnya saya.{domain}). Production: smkn7ptk.sch.id,
    | laptop dev: sisfo.test (lewat /etc/hosts).
    |
    */

    'domain' => env('SISFO_DOMAIN', 'sisfo.test'),

];
