<?php

namespace App\Console\Commands;

use App\Models\SchoolYear;
use App\Services\Enrolment\EnrolmentDecision;
use Illuminate\Console\Command;

class StartSchoolYear extends Command
{
    protected $signature = 'jangpro:rentree {annee : Libellé de l\'année, par exemple 2027-2028} {--force : Sans confirmation}';

    protected $description = "Rentrée : l'année devient l'année en cours et les élèves inscrits ou réinscrits rejoignent leur classe.";

    public function handle(EnrolmentDecision $decision): int
    {
        $year = SchoolYear::where('label', $this->argument('annee'))->first();
        if (! $year) {
            $this->error('Année inconnue.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm("Passer à l'année {$year->label} ? Les tableaux de bord basculeront sur cette année.")) {
            return self::SUCCESS;
        }

        $result = $decision->startYear($year);
        $this->info("Année {$year->label} en cours. {$result['moved']} élève(s) affecté(s) à leur nouvelle classe.");

        return self::SUCCESS;
    }
}
