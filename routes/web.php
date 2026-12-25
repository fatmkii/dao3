<?php

use Illuminate\Support\Facades\Route;

Route::view('/privacy/android', 'privacy.android')->name('privacy.android');

Route::get('/{path}', function () {
    return response()->view('index')->header('Content-Security-Policy', "script-src-attr 'none'; object-src 'none'; base-uri 'none'");
})->where('path', '.*');
