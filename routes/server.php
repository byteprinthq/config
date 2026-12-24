<?php

use Config\ConfigController;
use Illuminate\Support\Facades\Route;

// /api/client/servers/{server}/extensions/config. The panel lets every person of a server through: each action checks its own right.
Route::get('/', [ConfigController::class, 'page']);
Route::get('/file', [ConfigController::class, 'file']);
Route::put('/file', [ConfigController::class, 'save']);
Route::post('/secret', [ConfigController::class, 'secret']);
Route::post('/compare', [ConfigController::class, 'compare']);
Route::post('/begin', [ConfigController::class, 'begin']);
Route::get('/versions', [ConfigController::class, 'versions']);
Route::get('/versions/{version}', [ConfigController::class, 'version'])->whereNumber('version');
Route::post('/versions/{version}/back', [ConfigController::class, 'back'])->whereNumber('version');
Route::get('/icon', [ConfigController::class, 'icon']);
Route::post('/icon', [ConfigController::class, 'putIcon']);
Route::delete('/icon', [ConfigController::class, 'dropIcon']);
Route::post('/icon/back', [ConfigController::class, 'oldIcon']);
