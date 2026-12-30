<?php

use Jtech\Support\Env;

return [
    'main' => [
        'driver'   => Env::get('DB_DRIVER', 'mysql'),
        'host'     => Env::get('DB_HOST', '127.0.0.1'),
        'port'     => Env::get('DB_PORT', 3306),
        'database' => Env::get('DB_DATABASE', 'jtech_main'),
        'username' => Env::get('DB_USERNAME', 'root'),
        'password' => Env::get('DB_PASSWORD', ''),
    ]
];
