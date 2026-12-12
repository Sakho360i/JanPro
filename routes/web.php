<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ReminderController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Enseignant\HomeController as EnseignantHome;
use App\Http\Controllers\Parent\HomeController as ParentHome;
use App\Http\Controllers\Parent\PaymentController as ParentPayment;
use App\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

// Page publique « Installer l'appli JàngPro » (lien à partager aux familles et aux enseignants).
Route::view('/appli', 'appli')->name('appli');

Route::middleware('guest')->group(function () {
    Route::get('/connexion', [LoginController::class, 'create'])->name('login');
    Route::post('/connexion', [LoginController::class, 'store'])->middleware('throttle:20,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', [LoginController::class, 'destroy'])->name('logout');

    // Redirige chaque utilisateur vers l'accueil de son rôle.
    Route::get('/', fn () => redirect()->route(auth()->user()->role->homeRoute()))->name('home');

    // Direction et secrétariat.
    Route::middleware('role:admin,secretariat')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('/mensualites/{fee}/relance', [ReminderController::class, 'store'])->name('fees.remind');
        Route::post('/relances', [ReminderController::class, 'bulk'])->name('reminders.bulk')->middleware('throttle:6,1');

        // Scolarité et paiements (les enseignants n'y ont pas accès).
        Route::get('/paiements', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/paiements', [PaymentController::class, 'store'])->name('payments.store');
        Route::get('/paiements/export', [PaymentController::class, 'export'])->name('payments.export');
        Route::get('/recus/{receipt}', [PaymentController::class, 'receipt'])->name('receipts.show');
    });

    // Dossiers élèves : la policy filtre selon le rôle (enseignant = ses classes).
    Route::middleware('role:admin,secretariat,enseignant')->group(function () {
        Route::get('/eleves', [StudentController::class, 'index'])->name('students.index');
    });
    Route::get('/eleves/{student}', [StudentController::class, 'show'])->name('students.show');

    Route::middleware('role:enseignant')->get('/enseignant', EnseignantHome::class)->name('enseignant.accueil');
    Route::middleware('role:parent')->prefix('parent')->name('parent.')->group(function () {
        Route::get('/', ParentHome::class)->name('accueil');
        Route::post('/paiements', [ParentPayment::class, 'store'])->name('payments.store')->middleware('throttle:10,1');
        Route::get('/paiements/{intent}', [ParentPayment::class, 'show'])->name('payments.show')->whereUuid('intent');
        Route::post('/paiements/{intent}/confirmer', [ParentPayment::class, 'confirm'])->name('payments.confirm')->whereUuid('intent');
        Route::post('/paiements/{intent}/annuler', [ParentPayment::class, 'cancel'])->name('payments.cancel')->whereUuid('intent');
        Route::get('/recus/{receipt}', [ParentPayment::class, 'receipt'])->name('receipts.show');
    });

    require __DIR__.'/notes.php';
});

// Module « Appel dématérialisé ».
require __DIR__.'/appel.php';

// Module « Messages / Communication parents ».
require __DIR__.'/messages.php';

// Module « Inscriptions en ligne ».
require __DIR__.'/inscriptions.php';

// Module « Cantine ».
require __DIR__.'/cantine.php';

// Module « Transport scolaire ».
require __DIR__.'/transport.php';

// Module « Emplois du temps ».
require __DIR__.'/emplois.php';

// Module « Cahier de textes ».
require __DIR__.'/cahier.php';

// Réglages de l'école (tarifs, horaires, règles).
require __DIR__.'/reglages.php';
