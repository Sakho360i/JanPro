<?php

namespace Database\Seeders;

use App\Enums\MessageChannel;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\AnnouncementSender;
use App\Services\Messaging\ConversationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Échanges FICTIFS du module Messages (à lancer après DemoSchoolSeeder) :
 * une annonce à toute l'école, une à la CM2 A, et deux conversations de Mme Ndiaye.
 */
class DemoMessagesSeeder extends Seeder
{
    public function run(ConversationService $conversations, AnnouncementSender $announcements): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        $director = User::where('email', 'directeur@baobabs.test')->firstOrFail();
        $teacher = User::where('email', 'enseignant@baobabs.test')->firstOrFail();
        $parent = User::where('email', 'parent@baobabs.test')->firstOrFail();
        $guardian = Guardian::where('user_id', $parent->id)->firstOrFail();
        $awa = Student::where('first_name', 'Awa')->where('last_name', 'Ndiaye')->firstOrFail();
        $ibou = Student::where('first_name', 'Ibou')->where('last_name', 'Ndiaye')->firstOrFail();
        $cm2a = Classroom::where('name', 'CM2 A')->firstOrFail();
        $now = Carbon::now();

        Carbon::setTestNow($now->copy()->subDays(3)->setTime(10, 0));
        $announcements->send($director, [
            'title' => 'Réunion des parents samedi 9 h',
            'body' => "Chers parents,\nLa réunion de rentrée du 1er trimestre aura lieu ce samedi à 9 h dans la cour de l'école. Nous parlerons des compositions et de la remise des bulletins du 18 décembre.\nMerci de votre présence.",
            'sms_body' => 'Reunion des parents samedi a 9h a l\'ecole (compositions et bulletins). Merci de venir.',
            'audience' => 'ecole',
            'audience_value' => null,
            'channels' => ['sms'],
        ]);

        Carbon::setTestNow($now->copy()->subDays(1)->setTime(16, 30));
        $announcements->send($director, [
            'title' => 'Sortie au musée de Thiès jeudi',
            'body' => "La CM2 A visitera le musée jeudi matin. Prévoir une bouteille d'eau et 500 FCFA pour le transport.",
            'sms_body' => null,
            'audience' => 'classe',
            'audience_value' => (string) $cm2a->id,
            'channels' => [],
        ]);

        Carbon::setTestNow($now->copy()->subDays(2)->setTime(18, 5));
        $c1 = $conversations->start($teacher, $awa, $guardian, $teacher, 'Devoirs de mathématiques', "Bonjour Madame Ndiaye, Awa n'a pas rendu ses deux derniers devoirs de maths. Pouvez-vous l'aider à s'organiser à la maison ? Merci.", null, MessageChannel::Sms);
        Carbon::setTestNow($now->copy()->subDays(2)->setTime(20, 40));
        $conversations->post($c1, $parent, "Bonsoir M. Sène, merci de m'avoir prévenue. Je vais vérifier ses cahiers chaque soir.", null);

        Carbon::setTestNow($now->copy()->subHours(5));
        $conversations->start($parent, $ibou, $guardian, null, 'Rendez-vous avec la direction', "Bonjour, je souhaite rencontrer le directeur au sujet du transport d'Ibou. Quel jour est possible ?", null);

        Carbon::setTestNow();
    }
}
