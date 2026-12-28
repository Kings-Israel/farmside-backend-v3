<?php

use App\Http\Controllers\BookingController;
use App\Http\Controllers\GalleryChapterController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\GalleryItemController;
use App\Http\Controllers\GalleryVisitorController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\PublicGalleryController;
use App\Http\Controllers\WebContentController;
use App\Http\Controllers\WebMediaController;
use App\Models\Booking;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::get('dashboard', function () {
    return Inertia::render('Dashboard', [
        'confirmedBookings' => Booking::query()
            ->whereNotNull('confirmed_at')
            ->whereNull('completed_at')
            ->whereNull('forfeited_at')
            ->orderBy('event_date')
            ->get(),
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/web-content', [WebContentController::class, 'index'])->name('web-content.index');
Route::post('/web-content', [WebContentController::class, 'update'])->middleware(['auth'])->name('web-content.update');
Route::get('/web-media', [WebMediaController::class, 'index'])->name('web-media.index');
Route::post('/web-media/add', [WebMediaController::class, 'store'])->middleware(['auth'])->name('web-media.store');
Route::post('/web-media/update', [WebMediaController::class, 'update'])->middleware(['auth'])->name('web-media.update');
Route::get('/bookings', [BookingController::class, 'index'])->middleware(['auth'])->name('bookings.index');
Route::post('/bookings', [BookingController::class, 'adminStore'])->middleware(['auth'])->name('bookings.adminStore');
Route::patch('/bookings/{booking}/confirm', [BookingController::class, 'confirm'])->middleware(['auth'])->name('bookings.confirm');
Route::patch('/bookings/{booking}/complete', [BookingController::class, 'complete'])->middleware(['auth'])->name('bookings.complete');
Route::patch('/bookings/{booking}/forfeit', [BookingController::class, 'forfeit'])->middleware(['auth'])->name('bookings.forfeit');

// Managing the offers shown on the website
Route::middleware(['auth'])->prefix('offers')->name('offers.')->group(function () {
    Route::get('/', [OfferController::class, 'index'])->name('index');
    Route::post('/', [OfferController::class, 'store'])->name('store');
    // POST rather than PATCH, because PHP only reads uploaded files from POST requests.
    Route::post('/{offer}', [OfferController::class, 'update'])->name('update');
    Route::delete('/{offer}', [OfferController::class, 'destroy'])->name('destroy');
});

// Managing galleries
Route::middleware(['auth'])->prefix('galleries')->name('galleries.')->scopeBindings()->group(function () {
    Route::get('/', [GalleryController::class, 'index'])->name('index');
    Route::post('/', [GalleryController::class, 'store'])->name('store');
    Route::get('/{gallery}', [GalleryController::class, 'show'])->name('show');
    Route::patch('/{gallery}', [GalleryController::class, 'update'])->name('update');
    Route::delete('/{gallery}', [GalleryController::class, 'destroy'])->name('destroy');

    Route::post('/{gallery}/chapters', [GalleryChapterController::class, 'store'])->name('chapters.store');
    Route::patch('/{gallery}/chapters/order', [GalleryChapterController::class, 'reorder'])->name('chapters.reorder');
    Route::patch('/{gallery}/chapters/{chapter}', [GalleryChapterController::class, 'update'])->name('chapters.update');
    Route::delete('/{gallery}/chapters/{chapter}', [GalleryChapterController::class, 'destroy'])->name('chapters.destroy');

    Route::post('/{gallery}/uploads', [GalleryItemController::class, 'upload'])->name('items.upload');
    Route::patch('/{gallery}/items', [GalleryItemController::class, 'move'])->name('items.move');
    Route::delete('/{gallery}/items', [GalleryItemController::class, 'destroy'])->name('items.destroy');
});

// The share link sent to clients
Route::prefix('g/{gallery:slug}')->name('gallery.')->group(function () {
    Route::get('/', [PublicGalleryController::class, 'show'])->name('show');
    Route::get('/media/{item}/{size}', [PublicGalleryController::class, 'media'])
        ->scopeBindings()->whereIn('size', ['thumb', 'preview', 'video'])->name('media');
    Route::get('/download', [PublicGalleryController::class, 'downloadAll'])->name('download-all');
    Route::get('/download/{item}', [PublicGalleryController::class, 'download'])->scopeBindings()->name('download');
    Route::post('/sign-in', [GalleryVisitorController::class, 'sendLink'])->middleware('throttle:gallery-sign-in')->name('sign-in');
    Route::get('/verify/{visitor}', [GalleryVisitorController::class, 'verify'])->withoutScopedBindings()->name('verify');
    Route::post('/sign-out', [GalleryVisitorController::class, 'logout'])->name('sign-out');
});

require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';
