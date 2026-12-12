<?php

namespace App\Console\Commands;

use App\Services\Transport\TransportInvoicer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class InvoiceTransportFees extends Command
{
    protected $signature = 'jangpro:facturer-transport {--mois= : Mois à facturer, au format AAAA-MM (défaut : mois en cours)}';

    protected $description = 'Crée le forfait transport du mois pour chaque élève inscrit (sans doublon).';

    public function handle(TransportInvoicer $invoicer): int
    {
        $option = $this->option('mois');
        if ($option !== null && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option)) {
            $this->error('Format attendu : AAAA-MM.');

            return self::INVALID;
        }

        $month = $option ? Carbon::createFromFormat('!Y-m', $option) : Carbon::today();
        $result = $invoicer->invoice($month);

        if ($result['skipped']) {
            $this->warn("Aucune facturation : {$month->format('Y-m')} est hors de l'année scolaire en cours.");

            return self::SUCCESS;
        }

        $this->info("{$result['created']} forfait(s) transport créé(s) pour {$month->format('Y-m')}, {$result['existing']} existaient déjà.");

        return self::SUCCESS;
    }
}
