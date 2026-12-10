<?php

namespace App\Console\Commands;

use App\Services\Enrolment\SchoolYears;
use Illuminate\Console\Command;

class PrepareNextSchoolYear extends Command
{
    protected $signature = 'jangpro:preparer-annee';

    protected $description = "Ouvre l'année scolaire suivante (mêmes classes et mensualités) pour les inscriptions et réinscriptions.";

    public function handle(SchoolYears $years): int
    {
        $next = $years->prepareNext();
        if (! $next) {
            $this->error('Aucune année scolaire en cours.');

            return self::FAILURE;
        }
        $this->info("Année {$next->label} prête ({$next->classrooms()->count()} classes).");

        return self::SUCCESS;
    }
}
