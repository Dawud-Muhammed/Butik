<?php

// Match the public static cache policy in the local Artisan server. Let Laravel
// handle all other requests including private media and authenticated downloads.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '';
if (in_array($_SERVER['REQUEST_METHOD'], ['HEAD', 'GET'], true)
    && preg_match('~^/showroom/(looks|products|studios|workshop)/[a-z-]+\.webp$~D', $path)
    && preg_match('/^v=[a-f0-9]{16}$/D', $_SERVER['QUERY_STRING'] ?? '')
    && is_file(__DIR__.'/public'.$path)) {
    header('Content-Type: image/webp');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Content-Length: '.filesize(__DIR__.'/public'.$path));
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        readfile(__DIR__.'/public'.$path);
    }

    return true;
}

return require __DIR__.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
