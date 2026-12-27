<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;

Route::view('/privacy/android', 'privacy.android')->name('privacy.android');

Route::get('/{path}', function () {
    $scripts = "'self' https://imgbb.com/upload.js https://freeimage.host/sdk/pup.js";
    if (Vite::isRunningHot()) {
        $scripts .= ' '.trim(file_get_contents(Vite::hotFile()));
    }

    return response()->view('index')->header('Content-Security-Policy',
        "script-src $scripts; script-src-attr 'none'; object-src 'none'; base-uri 'none'");
})->where('path', '.*');
