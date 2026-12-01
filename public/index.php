<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// expose_php peut être actif chez l'hébergeur : on retire l'en-tête (ZAP 10037).
header_remove('X-Powered-By');

// Maintenance pendant un déploiement (deploiement/deployer.sh) : seule la
// route de migration reste accessible, elle est protégée par son jeton.
require __DIR__.'/../bootstrap/maintenance.php';
$down = __DIR__.'/../../partage/storage/framework/down';
if (chamrousse_bloque_par_maintenance($down, (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
    http_response_code(503);
    header('Retry-After: 120');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; font-src 'self'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    echo chamrousse_page_maintenance($down, time());
    exit;
}

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
