<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/privacy', fn () => view('privacy'));

// Served explicitly through Laravel (rather than relying on the webserver to
// serve public/pdf-viewer/* directly) because this host routes every request
// through index.php regardless of whether a matching static file exists.
//
// Content-Type is set explicitly rather than left to automatic guessing: production's
// fileinfo/libmagic database misdetects these .css/.mjs files (e.g. reader.css as
// "text/x-asm"), and WebKit refuses to apply a stylesheet or run a module script whose
// response doesn't carry a real CSS/JS MIME type.
Route::get('/pdf-viewer/{path?}', function (?string $path = null) {
    $path = $path ?: 'reader.html';
    $root = realpath(public_path('pdf-viewer'));
    $full = realpath(public_path('pdf-viewer/'.$path));

    abort_if($full === false || $root === false || ! str_starts_with($full, $root), 404);

    $mimeByExtension = [
        'html' => 'text/html',
        'css' => 'text/css',
        'js' => 'application/javascript',
        'mjs' => 'application/javascript',
    ];
    $extension = strtolower(pathinfo($full, PATHINFO_EXTENSION));

    return response()->file($full, [
        'Content-Type' => $mimeByExtension[$extension] ?? mime_content_type($full),
    ])
        // These files are still under active iteration — a stale on-device cache of a
        // previously-broken response (e.g. the pre-fix "text/x-asm" reader.css) must not
        // outlive a fix. Revisit once the viewer is stable. Set after construction: passing
        // Cache-Control through the headers array is silently overridden by
        // BinaryFileResponse's own default caching headers.
        ->setCache(['no_store' => true]);
})->where('path', '.*');
