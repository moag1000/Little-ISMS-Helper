<?php

// Router for `php -S` (test instance): real files under public/ are served as they are, everything else goes to
// the front controller.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . '/../../public' . $path;
if ($path !== '/' && is_file($file) && !str_ends_with($path, '.php')) {
    return false;
}
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../../public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/../../public/index.php';
