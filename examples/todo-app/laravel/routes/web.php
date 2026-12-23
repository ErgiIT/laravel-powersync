<?php

declare(strict_types=1);

use App\Http\Controllers\DemoTokenController;
use ErgiAliko\PowerSync\Upload\UploadController;
use Illuminate\Support\Facades\Route;

// The demo client has these two paths built in. Your own client can use /api/powersync/token and /api/powersync/upload.
Route::get('/api/auth/token', DemoTokenController::class);
Route::post('/api/data', UploadController::class);

// Every other page belongs to the demo client.
Route::get('/{path?}', fn () => response()->file(public_path('index.html')))->where('path', '(?!api/).*');
