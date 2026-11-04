<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public contact details
    |--------------------------------------------------------------------------
    |
    | Shown in the site footer and in the structured data. Leave a value empty
    | to hide it. Only publish details that have been confirmed by Maidora.
    |
    */

    'email' => env('MAIDORA_EMAIL'),

    'phone' => env('MAIDORA_PHONE'),

    /*
    |--------------------------------------------------------------------------
    | Quote requests
    |--------------------------------------------------------------------------
    |
    | Address that receives the quote requests submitted from the website.
    |
    */

    'quote_recipient' => env('MAIDORA_QUOTE_EMAIL', env('MAIL_FROM_ADDRESS')),

];
