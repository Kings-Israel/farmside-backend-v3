<?php

use App\Http\Controllers\BookingController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\WebContentController;
use App\Http\Controllers\WebMediaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/web-content', [WebContentController::class, 'index'])->name('web-content.index');
Route::get('/web-media', [WebMediaController::class, 'index'])->name('web-media.index');

Route::get('/offers', [OfferController::class, 'live'])->name('offers.live');
Route::get('/offers/{offer}/images/{file}', [OfferController::class, 'image'])->name('offers.image');

Route::post('/bookings', [BookingController::class, 'store']);

Route::post('/bookings/analyze', [BookingController::class, 'analyze']);

Route::post('/contact', [\App\Http\Controllers\ContactController::class, 'index']);
