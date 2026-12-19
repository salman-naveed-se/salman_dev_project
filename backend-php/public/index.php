<?php

declare(strict_types=1);

// Front controller: every request is rewritten here by Apache (see docker/apache.conf).
require dirname(__DIR__) . '/vendor/autoload.php';

use App\App;
use App\Config;
use App\Http\Request;

(new App(Config::fromEnv()))->handle(Request::fromGlobals())->send();
