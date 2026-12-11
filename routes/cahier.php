<?php

use App\Http\Controllers\Admin\LogbookController as AdminLogbook;
use App\Http\Controllers\Enseignant\LogbookController as EnseignantLogbook;
use App\Http\Controllers\Parent\HomeworkController as ParentHomework;
use Illuminate\Support\Facades\Route;

/*
| Module « Cahier de textes » : l'enseignant note ses séances et le travail à
| faire, le parent voit les devoirs, la direction contrôle et vise chaque semaine.
*/
Route::middleware('auth')->group(function () {
    Route::middleware('role:enseignant')->prefix('enseignant/cahier')->name('enseignant.cahier.')->group(function () {
        Route::get('/', [EnseignantLogbook::class, 'index'])->name('index');
        Route::post('/', [EnseignantLogbook::class, 'store'])->name('store')->middleware('throttle:60,1');
        Route::get('/{entry}/modifier', [EnseignantLogbook::class, 'edit'])->name('edit');
        Route::put('/{entry}', [EnseignantLogbook::class, 'update'])->name('update')->middleware('throttle:60,1');
        Route::delete('/{entry}', [EnseignantLogbook::class, 'destroy'])->name('destroy');
    });

    // Consultation : direction et secrétariat. Visa : direction seule (contrôleur).
    Route::middleware('role:admin,secretariat')->prefix('admin/cahier')->name('admin.cahier.')->group(function () {
        Route::get('/', [AdminLogbook::class, 'index'])->name('index');
        Route::get('/{classroom}', [AdminLogbook::class, 'show'])->name('show');
        Route::post('/{classroom}/visa', [AdminLogbook::class, 'sign'])->name('visa');
        Route::delete('/{classroom}/visa', [AdminLogbook::class, 'unsign'])->name('visa.destroy');
    });

    Route::middleware('role:parent')->get('/parent/devoirs/{student?}', ParentHomework::class)->name('parent.devoirs');
});
