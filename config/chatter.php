<?php

return [

    /*
    | Posts per user per minute. System tracking is not limited.
    |
    | Related-record (hasMany line) tracking is configured on the resource
    | Chatter fluent API, not here:
    |
    |     public static function chatter(Chatter $chatter): Chatter
    |     {
    |         return $chatter->trackRelations([
    |             'lines' => ['description', 'qty', 'price'],
    |         ]);
    |     }
    |
    | trackRelation('customer_id') is separate: it formats BelongsTo FK
    | changes on the parent. trackRelations() logs child create/update/delete
    | onto the parent timeline.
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
