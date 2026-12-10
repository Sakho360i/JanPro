<?php

use App\Http\Controllers\Admin\AbsenceController as AdminAbsence;
use App\Http\Controllers\Enseignant\AttendanceController;
use App\Http\Controllers\Parent\AbsenceController as ParentAbsence;
use Illuminate\Support\Facades\Route;

/*
| Module « Appel dématérialisé » (maquette page 3) : appel par l'enseignant,
| suivi par la direction, justification par les parents.
*/
Route::middleware('auth')->group(function () {
    Route::middleware('role:enseignant')->prefix('enseignant/appel')->name('enseignant.appel.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('/{classroom}', [AttendanceController::class, 'show'])->name('show');
        Route::post('/{classroom}', [AttendanceController::class, 'store'])->name('store')->middleware('throttle:30,1');
    });

    Route::middleware('role:admin,secretariat')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/absences', [AdminAbsence::class, 'index'])->name('absences.index');
        Route::post('/absences/{record}/decision', [AdminAbsence::class, 'review'])->name('absences.review');
    });

    Route::middleware('role:parent')->prefix('parent')->name('parent.')->group(function () {
        Route::get('/absences', [ParentAbsence::class, 'index'])->name('absences.index');
        Route::post('/absences/{record}/justification', [ParentAbsence::class, 'justify'])->name('absences.justify')->middleware('throttle:20,1');
    });
});
