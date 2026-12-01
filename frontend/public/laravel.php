<?php

/**
 * Runs the shop API without Node (XAMPP / Apache / shared hosting).
 * .htaccess sends every /api/* request here; pages, scripts and images are served by Apache directly.
 * Looks for the Laravel "backend" folder next to the project (../../backend) or next to the web root (../backend).
 */

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$backend = null;
foreach ([__DIR__.'/../../backend', __DIR__.'/../backend', __DIR__.'/../tos-decor-backend'] as $dir) {
    if (is_file($dir.'/bootstrap/app.php')) {
        $backend = realpath($dir);
        break;
    }
}
if (! $backend) {
    http_response_code(500);
    header('Content-Type: application/json');
    exit(json_encode(['message' => 'Backend folder not found. Put the "backend" folder next to the web root (see README).']));
}
if (! getenv('UPLOAD_PATH')) {
    putenv('UPLOAD_PATH='.__DIR__.'/uploads');
    $_ENV['UPLOAD_PATH'] = $_SERVER['UPLOAD_PATH'] = __DIR__.'/uploads';
}

if (file_exists($maintenance = $backend.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $backend.'/vendor/autoload.php';
$app = require_once $backend.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
