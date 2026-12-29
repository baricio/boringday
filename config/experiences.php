<?php

use App\Services\Sympla\SymplaClient;

return [

    /*
    |--------------------------------------------------------------------------
    | Experience Providers
    |--------------------------------------------------------------------------
    |
    | The external APIs to read experiences from, in the order their results
    | appear in the response. Each class must implement the contract
    | App\Contracts\ExperienceProvider and have a unique name.
    |
    */

    'providers' => [
        SymplaClient::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Freshness And Retention
    |--------------------------------------------------------------------------
    |
    | Stored experiences younger than "ttl_minutes" are served without calling
    | the external API. The database keeps the last "retention_days" days,
    | including today. Older ones are deleted only after new experiences
    | are stored, so they remain while the external APIs are failing.
    |
    */

    'ttl_minutes' => (int) env('EXPERIENCES_TTL_MINUTES', 30),

    'retention_days' => (int) env('EXPERIENCES_RETENTION_DAYS', 3),

    /*
    |--------------------------------------------------------------------------
    | Timezone
    |--------------------------------------------------------------------------
    |
    | Defines what "today" means and the offset of the dates in the response.
    | SYMPLA_TIMEZONE is the former name of this variable and still works
    | when EXPERIENCES_TIMEZONE is not set.
    |
    */

    'timezone' => env('EXPERIENCES_TIMEZONE', env('SYMPLA_TIMEZONE', 'America/Sao_Paulo')),

];
