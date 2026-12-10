<?php

use Illuminate\Support\Facades\Schedule;

// Facturation automatique : le 1er de chaque mois, avant les relances.
Schedule::command('jangpro:facturer')->monthlyOn(1, '06:00')->withoutOverlapping();

// Relances automatiques, du lundi au vendredi (heure configurable).
Schedule::command('jangpro:relances')->weekdays()->dailyAt(config('jangpro.reminders.send_at'))->withoutOverlapping();
