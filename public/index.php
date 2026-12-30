<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

define('ROOTPATH', dirname(__DIR__));
define('PUBLICPATH', __DIR__);
define('ROUTESPATH', ROOTPATH . '/routes');
define('SERVICESPATH', ROOTPATH . '/services');

require ROOTPATH . '/bootstrap/app.php';
