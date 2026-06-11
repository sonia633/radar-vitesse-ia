<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes Web — Dashboard
|--------------------------------------------------------------------------
| À fusionner dans routes/web.php.
*/

Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');
