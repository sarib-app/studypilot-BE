<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/privacy', fn () => view('privacy'));

// Served explicitly through Laravel (rather than relying on the webserver to
// serve public/pdf-viewer/* directly) because this host routes every request
// through index.php regardless of whether a matching static file exists.
Route::get('/pdf-viewer/{path?}', function (?string $path = null) {
    $path = $path ?: 'reader.html';
    $root = realpath(public_path('pdf-viewer'));
    $full = realpath(public_path('pdf-viewer/'.$path));

    abort_if($full === false || $root === false || ! str_starts_with($full, $root), 404);

    return response()->file($full);
})->where('path', '.*');
