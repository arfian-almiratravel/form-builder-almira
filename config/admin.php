<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Local / testing Admin Seeder
    |--------------------------------------------------------------------------
    |
    | Credentials for the idempotent AdminUserSeeder. Leave these empty in
    | .env.example; fill them only in local or test environments. Values are
    | never logged or rendered.
    |
    */

    'seed' => [
        'name' => env('ADMIN_NAME'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
