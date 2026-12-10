<?php

namespace Database\Seeders;

use App\Enums\EnrolmentSource;
use App\Enums\EnrolmentStatus;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\Enrolment\ApplicationIntake;
use App\Services\Enrolment\SchoolYears;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Inscriptions de démonstration (FICTIVES) : année 2027-2028 ouverte, trois
 * pré-inscriptions en attente comme sur le tableau de bord des maquettes, un refus.
 */
class DemoEnrolmentSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        $years = app(SchoolYears::class);
        $intake = app(ApplicationIntake::class);
        $next = $years->prepareNext();
        $current = SchoolYear::current();
        $secretariat = User::where('email', 'secretariat@baobabs.test')->first();
        $now = Carbon::now();

        $demo = [
            [$next, 'CI', 'Mariama', 'Gueye', '2021-05-14', 'F', 'Ndèye', 'Gueye', 'mère', '77 318 52 40', 'ndeye.gueye@exemple.test', null, EnrolmentSource::EnLigne, 3],
            [$next, '6e', 'Pape', 'Diatta', '2015-09-02', 'M', 'Lamine', 'Diatta', 'père', '76 845 21 07', 'lamine.diatta@exemple.test', 'École Notre-Dame, Thiès', EnrolmentSource::EnLigne, 1],
            [$current, 'CP', 'Aïda', 'Thiam', '2019-11-23', 'F', 'Seynabou', 'Thiam', 'mère', '78 102 66 91', null, 'Arrivée de Dakar en cours d\'année', EnrolmentSource::Secretariat, 0],
            [$next, '2nde', 'Omar', 'Kane', '2011-03-30', 'M', 'Aliou', 'Kane', 'tuteur', '70 551 39 12', 'aliou.kane@exemple.test', null, EnrolmentSource::EnLigne, 6],
        ];

        foreach ($demo as $i => [$year, $level, $first, $last, $birth, $gender, $gFirst, $gLast, $rel, $phone, $email, $school, $source, $daysAgo]) {
            $application = $intake->create([
                'school_year_id' => $year->id, 'desired_level' => $level,
                'first_name' => $first, 'last_name' => $last, 'birth_date' => $birth, 'gender' => $gender,
                'previous_school' => $school,
                'guardian_first_name' => $gFirst, 'guardian_last_name' => $gLast, 'relationship' => $rel,
                'guardian_phone' => $phone, 'guardian_email' => $email,
            ], $source, [], $source === EnrolmentSource::Secretariat ? $secretariat : null);
            $application->created_at = $now->copy()->subDays($daysAgo)->setTime(9 + $i, 15);
            $application->save();

            if ($i === 3) { // un dossier refusé, pour l'historique
                $application->status = EnrolmentStatus::Refusee;
                $application->decision_note = 'Classe de 2nde complète pour 2027-2028.';
                $application->reviewed_by = $secretariat?->id;
                $application->reviewed_at = $now->copy()->subDays(2);
                $application->save();
            }
        }
    }
}
