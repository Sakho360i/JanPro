<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Robots et agents IA qui scannent le site à la recherche de failles. */
class ScannerProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** Adresses essayées en premier par les scanners automatiques. */
    private const PROBES = [
        '/.env', '/.git/config', '/wp-admin/', '/wp-login.php', '/xmlrpc.php', '/phpmyadmin/',
        '/vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php', '/config.php', '/backup.sql',
        '/storage/logs/laravel.log', '/composer.json', '/server-status', '/.aws/credentials',
        '/admin.php', '/shell.php', '/cgi-bin/luci', '/actuator/env', '/database.zip',
        '/eleves?q=1%27%20UNION%20SELECT%20password%20FROM%20users--',
        '/connexion?next=../../../../etc/passwd',
    ];

    public function test_known_probes_get_a_neutral_404_and_are_logged(): void
    {
        Log::spy();

        foreach (self::PROBES as $i => $probe) {
            Cache::flush(); // chaque sonde testée seule, sans blocage de l'adresse
            $response = $this->get($probe);
            $response->assertNotFound();
            $this->assertSame('Page introuvable.', $response->getContent(), "Sonde $probe");
            $this->assertFalse($response->headers->has('X-Powered-By'));
        }

        Log::shouldHaveReceived('notice')->withArgs(fn ($m) => str_contains($m, 'Sonde de scanner'))->times(count(self::PROBES));
    }

    public function test_an_address_that_keeps_scanning_is_blocked_everywhere_for_a_while(): void
    {
        $this->get('/connexion')->assertOk();

        foreach (array_slice(self::PROBES, 0, 10) as $probe) {
            $this->get($probe)->assertNotFound();
        }

        // Même les vraies pages sont refusées à ce robot…
        $this->get('/connexion')->assertForbidden();
        $this->post('/connexion', ['email' => 'a@b.test', 'password' => 'x'])->assertForbidden();

        // …pendant 15 minutes seulement.
        $this->travel(16)->minutes();
        $this->get('/connexion')->assertOk();
    }

    public function test_real_users_are_not_mistaken_for_scanners(): void
    {
        $admin = User::factory()->role(Role::Admin)->create();
        foreach (['/connexion', '/appli', '/inscription', '/css/app.css', '/sw.js', '/manifest.json', '/up'] as $path) {
            $this->get($path);
        }
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/paiements?q=Diop')->assertOk();
        $this->actingAs($admin)->get('/eleves?q=Ndiaye')->assertOk();
    }

    public function test_a_robot_downloading_pages_in_bulk_is_slowed_down(): void
    {
        config(['securite.rate.guest' => 5]);

        for ($i = 0; $i < 5; $i++) {
            $this->get('/connexion')->assertOk();
        }
        $this->get('/connexion')->assertStatus(429)->assertSee('Trop de demandes')->assertHeader('Retry-After');
    }

    public function test_each_account_has_its_own_limit(): void
    {
        config(['securite.rate.user' => 3]);
        $parent = User::factory()->role(Role::Parent)->create();
        $other = User::factory()->role(Role::Parent)->create();

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($parent)->get('/parent')->assertOk();
        }
        $this->actingAs($parent)->get('/parent')->assertStatus(429);
        $this->actingAs($other)->get('/parent')->assertOk();
    }

    public function test_error_pages_reveal_nothing_technical(): void
    {
        config(['app.debug' => false]);
        $parent = User::factory()->role(Role::Parent)->create();

        $forbidden = $this->actingAs($parent)->get('/admin')->assertForbidden()->getContent();
        $missing = $this->actingAs($parent)->get('/messages/999999')->assertNotFound()->getContent();

        foreach ([$forbidden, $missing] as $page) {
            $this->assertStringContainsString('JàngPro', $page);
            foreach (['Laravel', 'Symfony', 'PHP', 'vendor/', 'Stack trace', 'SQLSTATE', base_path()] as $leak) {
                $this->assertStringNotContainsString($leak, $page);
            }
        }
    }
}
