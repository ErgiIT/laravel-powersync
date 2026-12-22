<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use YourVendor\PowerSync\Auth\JwksController;
use YourVendor\PowerSync\Auth\TokenController;
use YourVendor\PowerSync\Upload\UploadController;

Route::prefix(config('powersync.routes.prefix'))->name('powersync.')->group(function (): void {
    Route::get('jwks', JwksController::class)->name('jwks');

    Route::middleware(config('powersync.routes.middleware'))->group(function (): void {
        Route::get('token', TokenController::class)->name('token');
        Route::post('upload', UploadController::class)->name('upload');
    });
});
