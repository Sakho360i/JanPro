<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Appli installable (PWA) : manifeste, service worker, barre d'onglets, page « Installer l'appli ». */
class InstallableAppTest extends TestCase
{
    use RefreshDatabase;

    private function parentWithChild(): User
    {
        $student = Student::factory()->for(Classroom::factory()->create(['name' => 'CM2 A']))->create();
        $user = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->create();
        $guardian->user_id = $user->id;
        $guardian->save();
        $guardian->students()->attach($student, ['is_primary' => true]);

        return $user;
    }

    private function assertCspFriendly(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/i', $html, 'Pas de script en ligne (CSP).');
        $this->assertDoesNotMatchRegularExpression('/\sstyle=/i', $html, 'Pas de style en ligne (CSP).');
    }

    public function test_manifest_is_valid_and_its_icons_exist(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('JàngPro', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertStringStartsWith('./', $manifest['start_url']);

        $sizes = [];
        foreach ($manifest['icons'] as $icon) {
            $path = public_path($icon['src']);
            $this->assertFileExists($path);
            [$w, $h] = getimagesize($path);
            $this->assertSame($icon['sizes'], "{$w}x{$h}");
            $sizes[] = $icon['sizes'];
        }
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));

        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('js/pwa.js'));
        $this->assertFileExists(public_path('css/pwa.css'));
    }

    public function test_service_worker_never_keeps_staff_pages_and_forgets_copies_on_login_page(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("['/parent', '/enseignant', '/transport', '/messages', '/annonces']", $sw);
        $this->assertStringNotContainsString("'/admin'", $sw);
        $this->assertStringContainsString('caches.delete(PAGES_CACHE)', $sw);
        // L'ancien service worker de l'appel charge le nouveau.
        $this->assertStringContainsString("importScripts('sw.js')", file_get_contents(public_path('sw-appel.js')));
    }

    public function test_install_page_is_public(): void
    {
        $html = $this->get(route('appli'))->assertOk()
            ->assertSee('JàngPro sur votre téléphone')
            ->assertSee('Sur l\'écran d\'accueil', false)
            ->assertSee('manifest.json')
            ->getContent();

        $this->assertCspFriendly($html);
        $this->get(route('login'))->assertSee(route('appli'));
    }

    public function test_parent_pages_are_installable_with_tab_bar_and_offline_marks(): void
    {
        $html = $this->actingAs($this->parentWithChild())->get(route('parent.accueil'))->assertOk()->getContent();

        $this->assertStringContainsString('manifest.json', $html);
        $this->assertStringContainsString('js/pwa.js', $html);
        $this->assertStringContainsString('data-sw="'.asset('sw.js').'"', $html);
        $this->assertStringContainsString('data-copy="0"', $html);
        $this->assertStringContainsString('class="tabbar"', $html);
        $this->assertStringContainsString('href="'.route('parent.notes').'" data-offline', $html);
        $this->assertStringContainsString('href="'.route('parent.emploi').'" data-offline', $html);
        $this->assertCspFriendly($html);
    }

    public function test_teacher_mobile_pages_show_teacher_tabs(): void
    {
        $teacher = User::factory()->role(Role::Enseignant)->create();
        $html = $this->actingAs($teacher)->get(route('enseignant.cahier.index'))->assertOk()->getContent();

        $this->assertStringContainsString('class="tabbar"', $html);
        $this->assertStringContainsString(route('enseignant.appel.index'), $html);
        $this->assertStringNotContainsString(route('parent.notes'), $html);
    }

    public function test_staff_layout_is_installable_but_has_no_tab_bar(): void
    {
        $html = $this->actingAs(User::factory()->role(Role::Admin)->create())->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('manifest.json', $html);
        $this->assertStringNotContainsString('class="tabbar"', $html);
    }
}
