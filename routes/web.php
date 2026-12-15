<?php

use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

$serveFrontendFile = static function (string $relativePath): BinaryFileResponse {
    $frontendRoot = realpath(base_path('../frontend'));
    abort_if($frontendRoot === false, 404);

    $target = realpath($frontendRoot.DIRECTORY_SEPARATOR.ltrim($relativePath, '/\\'));
    abort_if(
        $target === false
        || ! str_starts_with($target, $frontendRoot.DIRECTORY_SEPARATOR)
        || ! is_file($target),
        404
    );

    $mimeMap = [
        'html' => 'text/html; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
    ];

    $extension = strtolower(pathinfo($target, PATHINFO_EXTENSION));
    $headers = isset($mimeMap[$extension]) ? ['Content-Type' => $mimeMap[$extension]] : [];

    return response()->file($target, $headers);
};

Route::get('/', fn () => $serveFrontendFile('index.html'));

Route::get('/{page}.html', fn (string $page) => $serveFrontendFile("{$page}.html"))
    ->where('page', 'index|report|history|education|login|register|admin');

Route::get('/{folder}/{path}', fn (string $folder, string $path) => $serveFrontendFile("{$folder}/{$path}"))
    ->where('folder', 'css|js|assets')
    ->where('path', '.*');
