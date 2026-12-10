<?php

return [

    /*
    | Posts per user per minute. System tracking is not limited.
    */
    'rate_limit' => 30,

    /*
    | Mail notifications at or above this count are queued.
    | Below it they send during the request.
    */
    'immediate_threshold' => 50,

    'force_queue' => false,

    'mail_domain' => env('CHATTER_MAIL_DOMAIN'),

    'inbound_token' => env('CHATTER_INBOUND_TOKEN'),

    'system_author' => 'System',

];
