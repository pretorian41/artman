<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__).'/.env');

if ($_SERVER['APP_DEBUG']) {
    umask(0o000);
}

// Isolated test photo storage.
$mediaDir = str_replace('%kernel.project_dir%', dirname(__DIR__), (string) $_SERVER['MEDIA_STORAGE_DIR']);
foreach (['originals', 'optimized', 'thumbnails'] as $subDir) {
    if (!is_dir($mediaDir.'/'.$subDir)) {
        mkdir($mediaDir.'/'.$subDir, 0o775, true);
    }
}
