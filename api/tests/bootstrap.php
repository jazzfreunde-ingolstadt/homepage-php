<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->overload(
    dirname(__DIR__).'/.env',
    dirname(__DIR__).'/.env.test',
);

$appEnv = $_ENV['APP_ENV'] ?? null;
if (!is_string($appEnv)) {
    throw new RuntimeException('APP_ENV must be defined as a string.');
}

$_SERVER['APP_ENV'] = $appEnv;
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] ?? null;

passthru(sprintf(
    'php "%s/../bin/console" cache:clear --env=%s --no-warmup',
    __DIR__,
    $appEnv
));
