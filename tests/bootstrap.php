<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Bootstrap de PHPUnit — bypass de PgBouncer (solo cuando aplica)
|--------------------------------------------------------------------------
|
| El Docker LOCAL inyecta DB_HOST=pgbouncer y DB_PORT=6432 como variables de proceso. PgBouncer en
| modo transacción no soporta el DDL de migrate:fresh (RefreshDatabase), así que los tests deben ir
| DIRECTO a Postgres. El problema: la clave 'url' de la conexión (env('DB_URL')) pasa por el
| ConfigurationUrlParser de Laravel y, si tiene valor, SOBRESCRIBE host/port; y DB_URL se resuelve
| vía getenv(), que lee el proceso. Por eso hay que machacar las tres fuentes que env() consulta
| ($_SERVER, $_ENV, putenv/getenv) ANTES de que se cargue Dotenv y Laravel evalúe config/database.php.
|
| PERO esto NO debe hardcodear 'postgres': en CI (GitHub Actions) el servicio Postgres es alcanzable
| por 127.0.0.1 (DB_HOST=127.0.0.1 a nivel de job), no por el hostname 'postgres' de la red de Docker
| local. Por eso el swap es CONDICIONAL: solo se reescribe host/port cuando el entorno apunta a
| PgBouncer; cualquier otro host configurado (127.0.0.1 en CI, lo que use un dev) se respeta.
*/

$currentHost = getenv('DB_HOST');
$currentPort = getenv('DB_PORT');

$pointsAtPgBouncer = $currentHost === 'pgbouncer'
    || $currentHost === false
    || $currentHost === ''
    || $currentPort === '6432';

// Siempre seguros en cualquier entorno: locale fijo en inglés (los asserts de texto del admin son en
// inglés) y sin emulación de prepares para el bypass directo a Postgres.
$forceEnv = [
    'DB_URL' => '',
    'DB_EMULATE_PREPARES' => 'false',
    'APP_LOCALE' => 'en',
];

// Solo redirige a Postgres directo cuando el entorno apunta a PgBouncer (Docker local).
if ($pointsAtPgBouncer) {
    $forceEnv['DB_HOST'] = 'postgres';
    $forceEnv['DB_PORT'] = '5432';
}

foreach ($forceEnv as $key => $value) {
    $_SERVER[$key] = $value;
    $_ENV[$key] = $value;
    putenv("{$key}={$value}");
}

require_once __DIR__.'/../vendor/autoload.php';
