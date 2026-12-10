<?php

// Module « Notes et bulletins ». Chargé depuis routes/web.php, dans le groupe « auth ».

use App\Http\Controllers\Admin\ResultsController;
use App\Http\Controllers\Enseignant\GradeController as EnseignantGrades;
use App\Http\Controllers\Parent\GradeController as ParentGrades;
use App\Http\Controllers\ReportCardController;
use Illuminate\Support\Facades\Route;

// Saisie des notes : enseignants (la policy limite aux matières qui leur sont affectées).
Route::middleware('role:enseignant')->prefix('enseignant')->name('enseignant.')->group(function () {
    Route::get('/notes', [EnseignantGrades::class, 'index'])->name('notes');
    Route::post('/evaluations', [EnseignantGrades::class, 'store'])->name('evaluations.store');
    Route::get('/evaluations/{evaluation}', [EnseignantGrades::class, 'show'])->name('evaluations.show');
    Route::put('/evaluations/{evaluation}/notes', [EnseignantGrades::class, 'update'])->name('evaluations.update')->middleware('throttle:120,1');
    Route::delete('/evaluations/{evaluation}', [EnseignantGrades::class, 'destroy'])->name('evaluations.destroy');
});

// Résultats, validation et bulletins : direction et secrétariat (validation = direction seule, via la policy).
Route::middleware('role:admin,secretariat')->prefix('admin/notes')->name('admin.notes.')->group(function () {
    Route::get('/', [ResultsController::class, 'index'])->name('index');
    Route::get('/{classroom}/trimestre/{term}', [ResultsController::class, 'show'])->name('show');
    Route::post('/{classroom}/trimestre/{term}/validation', [ResultsController::class, 'validateResults'])->name('validate');
    Route::delete('/{classroom}/trimestre/{term}/validation', [ResultsController::class, 'reopen'])->name('reopen');
    Route::get('/{classroom}/trimestre/{term}/bulletins.pdf', [ResultsController::class, 'reportCards'])->name('report-cards');
});

Route::middleware('role:parent')->get('/parent/notes/{student?}', ParentGrades::class)->name('parent.notes');

// Bulletin individuel : la policy vérifie le rôle, le lien parent-enfant et la validation.
Route::get('/bulletins/trimestre/{term}/eleve/{student}.pdf', ReportCardController::class)->name('report-cards.show');
