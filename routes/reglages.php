<?php

use App\Http\Controllers\Admin\SettingsController;
use Illuminate\Support\Facades\Route;

// Réglages de l'école : consultation direction + secrétariat, modification direction seule (contrôlée dans le contrôleur).
Route::middleware(['auth', 'role:admin,secretariat'])->prefix('admin/reglages')->name('admin.reglages.')->group(function () {
    Route::get('/', [SettingsController::class, 'edit'])->name('edit');
    Route::put('/{section}', [SettingsController::class, 'update'])->name('update')
        ->whereIn('section', array_keys(SettingsController::TITLES));
    Route::delete('/{section}', [SettingsController::class, 'reset'])->name('reset')
        ->whereIn('section', array_keys(SettingsController::TITLES));
});
