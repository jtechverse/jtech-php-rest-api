<?php

declare(strict_types=1);

use Jtech\Application;

return (new Application())->create(
    rootPath: dirname(__DIR__),
    route: dirname(__DIR__) . '/routes/api.php',
)->run();
