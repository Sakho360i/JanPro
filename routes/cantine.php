<?php

use App\Http\Controllers\Admin\CanteenController as AdminCanteen;
use App\Http\Controllers\Parent\CanteenController as ParentCanteen;
use Illuminate\Support\Facades\Route;

/*
| Module « Cantine » : menus de la semaine, inscriptions, pointage des repas
| (direction et secrétariat), forfait mensuel payé avec les mensualités, vue parent.
*/
Route::middleware('auth')->group(function () {
    Route::middleware('role:admin,secretariat')->prefix('admin/cantine')->name('admin.cantine.')->group(function () {
        Route::get('/', [AdminCanteen::class, 'index'])->name('index');
        Route::post('/menus', [AdminCanteen::class, 'saveMenus'])->name('menus.save');
        Route::get('/inscrits', [AdminCanteen::class, 'subscriptions'])->name('inscrits');
        Route::post('/inscrits', [AdminCanteen::class, 'subscribe'])->name('inscrits.store');
        Route::post('/inscrits/{subscription}/arret', [AdminCanteen::class, 'stop'])->name('inscrits.stop');
        Route::post('/inscrits/{subscription}/allergies', [AdminCanteen::class, 'updateAllergies'])->name('inscrits.allergies');
        Route::get('/pointage', [AdminCanteen::class, 'attendance'])->name('pointage');
        Route::get('/pointage/{classroom}', [AdminCanteen::class, 'attendance'])->name('pointage.classe');
        Route::post('/pointage/{classroom}', [AdminCanteen::class, 'saveAttendance'])->name('pointage.save')->middleware('throttle:60,1');
    });

    Route::middleware('role:parent')->prefix('parent/cantine')->name('parent.cantine.')->group(function () {
        Route::get('/', [ParentCanteen::class, 'index'])->name('index');
        Route::post('/{student}/inscription', [ParentCanteen::class, 'subscribe'])->name('subscribe')->middleware('throttle:10,1');
        Route::post('/{student}/arret', [ParentCanteen::class, 'stop'])->name('stop')->middleware('throttle:10,1');
        Route::post('/{student}/allergies', [ParentCanteen::class, 'updateAllergies'])->name('allergies')->middleware('throttle:10,1');
    });
});
