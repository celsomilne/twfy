<?php

/**
 * @file
 * Router for PHP's built-in server, doing for the live suite what Apache's rewrite rules (conf/httpd-docker.conf) do.
 */

require __DIR__ . '/settings.php';

$docs = dirname(__DIR__, 3) . '/www/docs';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = $_SERVER['QUERY_STRING'] ?? '';
$laravel = '#^/(user/login/?$|user/password(/|$)|account(/|$)|(mps|senators)/?$|(mp|senator)(/[^/]+){0,2}/?$|hansard(/(index\.php)?)?$|states(/|$))#';
// /debates/ and /senate/ go to Laravel for an item (?id=), or for a day (?d=) without a column (?c=).
$day = preg_match('#^/(debates|senate)(/(index\.php)?)?$#', $path)
    && (preg_match('/(^|&)id=[^&]/', $query) || (preg_match('/(^|&)d=[^&]/', $query) && !preg_match('/(^|&)c=/', $query)));

if (preg_match('#^/api/((get|convert).*)$#', $path, $m)) {
    $_GET['method'] = $m[1];
    $script = "$docs/api/index.php";
} elseif (preg_match('#^/api/docs/(.+)$#', $path, $m)) {
    $_GET['docs'] = 1;
    $_GET['method'] = $m[1];
    $script = "$docs/api/index.php";
} elseif ($day || preg_match($laravel, $path)) {
    $script = "$docs/laravel.php";
} elseif (is_file($docs . rtrim($path, '/') . '/index.php')) {
    $script = $docs . rtrim($path, '/') . '/index.php';
} else {
    // A file, served as it is or run as PHP.
    return false;
}
// The pages expect to run from their own folder, and in the global scope.
chdir(dirname($script));
require $script;
return true;
