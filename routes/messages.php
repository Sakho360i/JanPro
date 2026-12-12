<?php

use App\Http\Controllers\Admin\OutboundLogController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

/*
| Module « Messages / Communication parents » : fils école ↔ parents (tous les rôles,
| droits dans ConversationPolicy), annonces ciblées, cloche, historique des envois.
*/
Route::middleware('auth')->group(function () {
    // Les accompagnateurs de bus n'ont pas de messagerie avec les familles.
    Route::middleware('role:admin,secretariat,enseignant,parent')->group(function () {
        Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/nouveau', [MessageController::class, 'create'])->name('messages.create');
        Route::post('/messages', [MessageController::class, 'store'])->name('messages.store')->middleware('throttle:20,1');
        Route::get('/messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
        Route::post('/messages/{conversation}', [MessageController::class, 'reply'])->name('messages.reply')->middleware('throttle:30,1');
        Route::get('/messages/{conversation}/vocal/{message}', [MessageController::class, 'audio'])->name('messages.audio');

        Route::get('/annonces/{announcement}', [AnnouncementController::class, 'show'])->name('annonces.show');
        Route::get('/annonces/{announcement}/vocal', [AnnouncementController::class, 'audio'])->name('annonces.audio');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/lues', [NotificationController::class, 'readAll'])->name('notifications.read');
        Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    });

    Route::middleware('role:admin,secretariat')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/annonces', [AnnouncementController::class, 'index'])->name('annonces.index');
        Route::get('/annonces/nouvelle', [AnnouncementController::class, 'create'])->name('annonces.create');
        Route::post('/annonces', [AnnouncementController::class, 'store'])->name('annonces.store')->middleware('throttle:6,1');
        Route::get('/envois', OutboundLogController::class)->name('envois');
    });
});
