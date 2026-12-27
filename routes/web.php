<?php

use Illuminate\Support\Facades\Route;

// どの URL でも同じ HTML を返し、どの画面を出すかは Vue Router（resources/js/router）が決める。
// API（api/）と、ビルドしたファイル（build/）がないときは、画面ではなく 404 を返す。
Route::view('/{path?}', 'app')->where('path', '(?!api(?:/|$)|build/).*');
