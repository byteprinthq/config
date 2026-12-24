<?php

use Config\OwnerController;
use Illuminate\Support\Facades\Route;

// /api/admin/extensions/config: administrators only, the panel sees to that.
Route::get('/', [OwnerController::class, 'index']);
Route::post('/games', [OwnerController::class, 'add']);
Route::get('/games/{id}', [OwnerController::class, 'download'])->where('id', '[a-z][a-z0-9-]{1,39}');
Route::delete('/games/{id}', [OwnerController::class, 'remove'])->where('id', '[a-z][a-z0-9-]{1,39}');
Route::put('/locks', [OwnerController::class, 'lock']);
