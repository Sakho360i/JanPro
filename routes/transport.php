<?php

use App\Http\Controllers\Admin\TransportController as AdminTransport;
use App\Http\Controllers\Parent\TransportController as ParentTransport;
use App\Http\Controllers\Transport\TripController;
use Illuminate\Support\Facades\Route;

/*
| Module « Transport scolaire » : lignes, arrêts, véhicules et chauffeurs, inscriptions
| (forfait payé avec les mensualités), pointage dans le bus par l'accompagnateur
| (hors-ligne), alertes et suivi pour les parents.
*/
Route::middleware('auth')->group(function () {
    Route::middleware('role:admin,secretariat')->prefix('admin/transport')->name('admin.transport.')->group(function () {
        Route::get('/', [AdminTransport::class, 'index'])->name('index');
        Route::post('/lignes', [AdminTransport::class, 'storeLine'])->name('lignes.store');
        Route::get('/lignes/{line}', [AdminTransport::class, 'line'])->name('lignes.show');
        Route::post('/lignes/{line}', [AdminTransport::class, 'updateLine'])->name('lignes.update');
        Route::post('/lignes/{line}/arrets', [AdminTransport::class, 'saveStops'])->name('lignes.arrets');
        Route::get('/inscrits', [AdminTransport::class, 'subscriptions'])->name('inscrits');
        Route::post('/inscrits', [AdminTransport::class, 'subscribe'])->name('inscrits.store');
        Route::post('/inscrits/{subscription}/arret', [AdminTransport::class, 'stop'])->name('inscrits.stop');
        Route::get('/vehicules', [AdminTransport::class, 'fleet'])->name('vehicules');
        Route::post('/vehicules', [AdminTransport::class, 'saveVehicle'])->name('vehicules.store');
        Route::post('/vehicules/{vehicle}', [AdminTransport::class, 'saveVehicle'])->name('vehicules.update');
        Route::post('/chauffeurs', [AdminTransport::class, 'saveDriver'])->name('chauffeurs.store');
        Route::post('/chauffeurs/{driver}', [AdminTransport::class, 'saveDriver'])->name('chauffeurs.update');
    });

    // Pointage dans le bus : l'accompagnateur de la ligne, ou la direction et le secrétariat.
    Route::middleware('role:accompagnateur,admin,secretariat')->prefix('transport')->name('transport.')->group(function () {
        Route::get('/', [TripController::class, 'index'])->name('accueil');
        Route::get('/{line}/{period}', [TripController::class, 'show'])->name('trajet')->whereIn('period', ['matin', 'soir']);
        Route::post('/{line}/{period}', [TripController::class, 'store'])->name('trajet.store')->whereIn('period', ['matin', 'soir'])->middleware('throttle:30,1');
        Route::post('/{line}/{period}/retard', [TripController::class, 'delay'])->name('trajet.retard')->whereIn('period', ['matin', 'soir'])->middleware('throttle:6,1');
    });

    Route::middleware('role:parent')->prefix('parent/transport')->name('parent.transport.')->group(function () {
        Route::get('/', [ParentTransport::class, 'index'])->name('index');
        Route::post('/{student}/inscription', [ParentTransport::class, 'subscribe'])->name('subscribe')->middleware('throttle:10,1');
        Route::post('/{student}/arret', [ParentTransport::class, 'stop'])->name('stop')->middleware('throttle:10,1');
    });
});
