<?php

use App\Http\Controllers\Api\Public\BookingController;
use App\Http\Controllers\Api\Public\CatalogController;
use App\Http\Middleware\PublicApiCors;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API pública de reserva (M12). Prefijo real: /api/public/v1
| Sin sesión ni cookies. CORS y Origin en PublicApiCors; límites en RateLimiter (AppServiceProvider).
|--------------------------------------------------------------------------
*/

Route::prefix('public/v1')->middleware([PublicApiCors::class])->group(function (): void {
    Route::get('services', [CatalogController::class, 'services'])->middleware('throttle:public-read');
    Route::get('dentists', [CatalogController::class, 'dentists'])->middleware('throttle:public-read');
    Route::get('availability', [CatalogController::class, 'availability'])->middleware('throttle:public-read');

    Route::post('bookings', [BookingController::class, 'store'])->middleware('throttle:public-booking');
    Route::get('bookings/{code}', [BookingController::class, 'show'])->middleware('throttle:public-manage');
    Route::post('bookings/{code}/cancel', [BookingController::class, 'cancel'])->middleware('throttle:public-manage');
});

// Captación de prospectos (réplica DentalPin `leads`): entrada pública del formulario web.
require __DIR__.'/modules/leads-public.php';
