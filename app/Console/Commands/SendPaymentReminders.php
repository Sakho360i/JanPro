<?php

namespace App\Console\Commands;

use App\Services\ReminderService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendPaymentReminders extends Command
{
    protected $signature = 'jangpro:relances {--simulation-seche : Compte les envois sans rien enregistrer}';

    protected $description = 'Applique les règles de relance automatique (1er du mois, J+5, J+10). Envois simulés.';

    public function handle(ReminderService $reminders): int
    {
        $dry = (bool) $this->option('simulation-seche');
        $stats = $reminders->runAutomatic(Carbon::today(), $dry);

        $this->info(sprintf(
            '%s%d mensualité(s) relancée(s), %d message(s) %s, %d sans tuteur joignable.',
            $dry ? '[à blanc] ' : '',
            $stats['fees'],
            $stats['messages'],
            $dry ? 'prévus' : 'journalisés (simulation)',
            $stats['skipped'],
        ));

        return self::SUCCESS;
    }
}
