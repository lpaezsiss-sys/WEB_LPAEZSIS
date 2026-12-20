<?php
declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Ejecuta: composer install\n");
    exit(1);
}
require $autoload;

// Autoload del proyecto también cubre src/ vía composer.json;
// polyfills globales (compat 7.4) si existen.
$polyfills = dirname(__DIR__) . '/src/polyfills.php';
if (is_file($polyfills)) {
    require_once $polyfills;
}
