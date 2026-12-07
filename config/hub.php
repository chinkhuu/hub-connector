<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Connector switch
    |--------------------------------------------------------------------------
    |
    | The connector only answers when it is enabled AND a key id, a secret of
    | at least 32 characters and an adapter are configured. Otherwise every
    | hub route responds with 404, as if the package were not installed.
    |
    */

    'enabled' => (bool) env('HUB_ENABLED', true),

    'key_id' => env('HUB_KEY_ID'),

    /*
    |--------------------------------------------------------------------------
    | Signing secrets
    |--------------------------------------------------------------------------
    |
    | Requests are accepted when signed with any secret listed for the scope,
    | so a secret can be rotated without downtime: move the old value to
    | HUB_READ_SECRET_PREVIOUS, deploy, switch the hub, then remove it.
    |
    | The action secret signs requests that change data on this site, such as
    | checking a payment. Actions stay switched off until it is set, and it
    | must differ from the read secret.
    |
    */

    'secrets' => [
        'read' => array_values(array_filter([
            env('HUB_READ_SECRET'),
            env('HUB_READ_SECRET_PREVIOUS'),
        ])),
        'action' => array_values(array_filter([
            env('HUB_ACTION_SECRET'),
            env('HUB_ACTION_SECRET_PREVIOUS'),
        ])),
    ],

    /*
    |--------------------------------------------------------------------------
    | Domain
    |--------------------------------------------------------------------------
    |
    | The host the connector answers on. Leave it empty on a site with one
    | host. Set it on an app that serves many hosts, such as one per tenant,
    | so the hub routes exist on this host only and are a plain 404 on every
    | other one.
    |
    */

    'domain' => env('HUB_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Allowed IP addresses
    |--------------------------------------------------------------------------
    |
    | Comma separated IPs or CIDR ranges of the hub server. When empty, any
    | address may call the connector and only the signature protects it.
    |
    */

    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('HUB_ALLOWED_IPS', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Adapter
    |--------------------------------------------------------------------------
    |
    | The class that describes this site's data to the hub. It must implement
    | Chinkhuu\HubConnector\Contracts\HubAdapter.
    |
    */

    'adapter' => null,

    'path' => env('HUB_PATH', '_hub'),

    'currency' => env('HUB_CURRENCY', 'MNT'),

    /*
    |--------------------------------------------------------------------------
    | Tuning
    |--------------------------------------------------------------------------
    |
    | timestamp_tolerance: seconds a signed request stays valid.
    | cursor_lag: rows changed within the last N seconds are held back, so a
    |             transaction that is still committing cannot be skipped.
    | rate_limit: read requests per minute, per calling IP.
    | action_rate_limit: action requests per minute, per calling IP.
    |
    */

    'timestamp_tolerance' => 120,

    'cursor_lag' => 10,

    'rate_limit' => 120,

    'action_rate_limit' => 30,

    'page_size' => [
        'default' => 500,
        'max' => 1000,
    ],

];
