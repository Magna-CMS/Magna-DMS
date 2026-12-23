<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Magna\Dms\Http\Controllers\PortalController;
use Magna\Dms\Http\Controllers\PortalTokenController;

/*
|--------------------------------------------------------------------------
| Magna DMS web portal
|--------------------------------------------------------------------------
| Core mounts this file under the `web` group at the application root.
|
| The portal is behind Magna's own sign-in, so an anonymous visitor is sent to
| the login page and the usual login rules (two-factor included) apply. It then
| talks to /api/v1/dms with a short-lived bearer token minted by the token
| route below.
*/

Route::middleware('auth')->group(function (): void {
    Route::post('/dms/app/token', PortalTokenController::class)->name('dms.portal.token');

    // Hashed assets and icons from the built bundle, registered before the
    // catch-all so they are served as files rather than swallowed by the shell.
    Route::get('/dms/app/{path}', [PortalController::class, 'asset'])
        ->where('path', '[A-Za-z0-9._\-\/]+')
        ->name('dms.portal.asset');

    // Every other path under /dms hands over to Vue Router, so a deep link and
    // a refresh both land on the right screen.
    Route::get('/dms/{any?}', [PortalController::class, 'index'])
        ->where('any', '.*')
        ->name('dms.portal');
});
