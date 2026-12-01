<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Bootstrap de PHPUnit — bypass de PgBouncer
|--------------------------------------------------------------------------
|
| Docker inyecta DB_HOST=pgbouncer y DB_PORT=6432 como variables de proceso. PHPUnit las
| sobrescribe con <server force> / <env force>, pero la clave 'url' de la conexión (env('DB_URL'))
| pasa por ConfigurationUrlParser de Laravel y, si tiene valor, SOBRESCRIBE host/port con lo que
| contenga la URL — y la URL se resuelve vía getenv() que lee el proceso. Además, si existe un
| bootstrap/cache/config.php dentro del container (config:cache previo), nada de lo anterior importa.
|
| Este bootstrap machaca las tres fuentes que env() consulta ($_SERVER, $_ENV, putenv/getenv)
| ANTES de que se cargue Dotenv y ANTES de que Laravel evalúe config/database.php. Es imposible
| que env('DB_HOST') devuelva otra cosa que 'postgres' después de esto.
*/

$forceEnv = [
    'DB_HOST'              => 'postgres',
    'DB_PORT'              => '5432',
    'DB_URL'               => '',
    'DB_EMULATE_PREPARES'  => 'false',
    'APP_LOCALE'           => 'en',
];

foreach ($forceEnv as $key => $value) {
    $_SERVER[$key] = $value;
    $_ENV[$key]    = $value;
    putenv("{$key}={$value}");
}

require __DIR__.'/../vendor/autoload.php';
