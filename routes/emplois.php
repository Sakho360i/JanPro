<?php

use App\Http\Controllers\Admin\TimetableController as AdminTimetable;
use App\Http\Controllers\Enseignant\TimetableController as EnseignantTimetable;
use App\Http\Controllers\Parent\TimetableController as ParentTimetable;
use Illuminate\Support\Facades\Route;

/*
| Module « Emplois du temps » : la direction et le secrétariat construisent la
| grille de chaque classe sans conflit d'enseignant ni de salle ; l'enseignant
| voit son planning, le parent celui de la classe de son enfant.
*/
Route::middleware('auth')->group(function () {
    Route::middleware('role:admin,secretariat')->prefix('admin/emplois-du-temps')->name('admin.emplois.')->group(function () {
        Route::get('/', [AdminTimetable::class, 'index'])->name('index');
        Route::get('/classes/{classroom}', [AdminTimetable::class, 'classroom'])->name('classe');
        Route::post('/classes/{classroom}', [AdminTimetable::class, 'save'])->name('classe.save')->middleware('throttle:120,1');
        Route::post('/classes/{classroom}/retirer', [AdminTimetable::class, 'destroy'])->name('classe.destroy')->middleware('throttle:120,1');
        Route::get('/enseignants', [AdminTimetable::class, 'teachers'])->name('enseignants');
        Route::get('/enseignants/{teacher}', [AdminTimetable::class, 'teacher'])->name('enseignant');
        Route::get('/salles', [AdminTimetable::class, 'rooms'])->name('salles');
        Route::post('/salles', [AdminTimetable::class, 'storeRoom'])->name('salles.store');
        Route::get('/salles/{room}', [AdminTimetable::class, 'room'])->name('salle');
        Route::post('/salles/{room}/supprimer', [AdminTimetable::class, 'destroyRoom'])->name('salles.destroy');
    });

    Route::middleware('role:enseignant')->get('/enseignant/emploi-du-temps', EnseignantTimetable::class)->name('enseignant.emploi');
    Route::middleware('role:parent')->get('/parent/emploi-du-temps', ParentTimetable::class)->name('parent.emploi');
});
