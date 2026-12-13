<?php
$requested = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($requested === '/') {
    header('Location: /frontend/');
    exit;
}

$root = realpath(__DIR__);
$file = realpath(__DIR__ . $requested);
if ($file && ($file === $root || strpos($file, $root . DIRECTORY_SEPARATOR) === 0) && (is_file($file) || is_dir($file))) {
    return false;
}
require __DIR__ . '/index.php';
