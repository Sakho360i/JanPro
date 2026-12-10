<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ReminderController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Enseignant\HomeController as EnseignantHome;
use App\Http\Controllers\Parent\HomeController as ParentHome;
use App\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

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
    });

    // Dossiers élèves : la policy filtre selon le rôle (enseignant = ses classes).
    Route::middleware('role:admin,secretariat,enseignant')->group(function () {
        Route::get('/eleves', [StudentController::class, 'index'])->name('students.index');
    });
    Route::get('/eleves/{student}', [StudentController::class, 'show'])->name('students.show');

    Route::middleware('role:enseignant')->get('/enseignant', EnseignantHome::class)->name('enseignant.accueil');
    Route::middleware('role:parent')->get('/parent', ParentHome::class)->name('parent.accueil');
});
