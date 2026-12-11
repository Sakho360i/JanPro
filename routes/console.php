<?php

use Illuminate\Support\Facades\Schedule;

// Facturation automatique : le 1er de chaque mois, avant les relances.
Schedule::command('jangpro:facturer')->monthlyOn(1, '06:00')->withoutOverlapping();

// Forfait cantine du mois, juste après les mensualités (avant le SMS du lien de paiement).
Schedule::command('jangpro:facturer-cantine')->monthlyOn(1, '06:10')->withoutOverlapping();

// Relances automatiques, du lundi au vendredi (heure configurable).
Schedule::command('jangpro:relances')->weekdays()->dailyAt(config('jangpro.reminders.send_at'))->withoutOverlapping();
