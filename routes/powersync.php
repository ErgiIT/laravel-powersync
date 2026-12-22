<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use ErgiAliko\PowerSync\Auth\JwksController;
use ErgiAliko\PowerSync\Auth\TokenController;
use ErgiAliko\PowerSync\Upload\UploadController;

Route::prefix(config('powersync.routes.prefix'))->name('powersync.')->group(function (): void {
    Route::get('jwks', JwksController::class)->name('jwks');

    Route::middleware(config('powersync.routes.middleware'))->group(function (): void {
        Route::get('token', TokenController::class)->name('token');
        Route::post('upload', UploadController::class)->name('upload');
    });
});
