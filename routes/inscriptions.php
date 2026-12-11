<?php

use App\Http\Controllers\Admin\EnrolmentController;
use App\Http\Controllers\Admin\ReenrolmentController;
use App\Http\Controllers\Admin\RegistrationFeeController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Inscription\PublicEnrolmentController;
use App\Http\Controllers\Parent\ReenrolmentController as ParentReenrolment;
use Illuminate\Support\Facades\Route;

/*
| Module « Inscriptions en ligne » : formulaire public, file des dossiers,
| validation, réinscriptions, activation du compte parent.
*/

// Public, sans compte. Limite : 5 envois par heure et par adresse IP.
Route::get('/inscription', [PublicEnrolmentController::class, 'create'])->name('inscription.create');
Route::post('/inscription', [PublicEnrolmentController::class, 'store'])->name('inscription.store')->middleware('throttle:5,60');
Route::get('/inscription/merci', [PublicEnrolmentController::class, 'thanks'])->name('inscription.merci');

// Activation du compte parent (lien reçu par SMS).
Route::middleware('guest')->group(function () {
    Route::get('/activer-mon-compte/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/activer-mon-compte', [InvitationController::class, 'store'])->name('invitation.store')->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::middleware('role:admin,secretariat')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/inscriptions', [EnrolmentController::class, 'index'])->name('inscriptions.index');
        Route::get('/inscriptions/nouvelle', [EnrolmentController::class, 'create'])->name('inscriptions.create');
        Route::post('/inscriptions', [EnrolmentController::class, 'store'])->name('inscriptions.store');
        Route::get('/inscriptions/frais', [RegistrationFeeController::class, 'edit'])->name('registration-fees.edit');
        Route::post('/inscriptions/frais', [RegistrationFeeController::class, 'update'])->name('registration-fees.update');
        Route::get('/inscriptions/{application}', [EnrolmentController::class, 'show'])->name('inscriptions.show');
        Route::post('/inscriptions/{application}/valider', [EnrolmentController::class, 'approve'])->name('inscriptions.approve');
        Route::post('/inscriptions/{application}/refuser', [EnrolmentController::class, 'refuse'])->name('inscriptions.refuse');
        Route::get('/inscriptions/{application}/pieces/{document}', [EnrolmentController::class, 'document'])->name('inscriptions.document');

        Route::get('/reinscriptions', [ReenrolmentController::class, 'index'])->name('reinscriptions.index');
        Route::post('/reinscriptions', [ReenrolmentController::class, 'store'])->name('reinscriptions.store');
        Route::post('/annees/preparer', [ReenrolmentController::class, 'prepareYear'])->name('years.prepare');
    });

    Route::middleware('role:parent')->prefix('parent')->name('parent.')->group(function () {
        Route::get('/reinscriptions', [ParentReenrolment::class, 'index'])->name('reinscriptions.index');
        Route::post('/reinscriptions/{student}', [ParentReenrolment::class, 'store'])->name('reinscriptions.store')->middleware('throttle:10,1');
    });
});
