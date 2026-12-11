<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DemoSchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Date des maquettes : jeudi 10 décembre 2026.
        Carbon::setTestNow('2026-12-10 08:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_shows_demo_school_figures(): void
    {
        $this->seed(DemoSchoolSeeder::class);
        $director = User::where('email', 'directeur@copak.test')->first();

        $this->actingAs($director)->get('/admin')
            ->assertOk()
            ->assertSee('Bonjour, M. Diallo')
            ->assertSee('Jeudi 10 décembre 2026')
            ->assertSee('642')
            ->assertSee('Mensualités en retard')
            ->assertSee('Awa Ndiaye')
            ->assertSee('Moussa Sarr')
            ->assertSee('75'."\u{202F}".'000')
            ->assertSee('Wave')
            ->assertSee('Orange Money')
            ->assertSee('Activités récentes')
            ->assertSee('Gérer la cantine')
            ->assertSee('Rechercher un élève');
    }

    public function test_demo_parent_sees_awa_and_ibou(): void
    {
        $this->seed(DemoSchoolSeeder::class);
        $parent = User::where('email', 'parent@copak.test')->first();

        $this->actingAs($parent)->get('/parent')
            ->assertOk()
            ->assertSee('Awa · CM2 A')
            ->assertSee('Ibou · CE1 B')
            ->assertSee('Absent')
            ->assertSee('Retard de 56 jours')
            ->assertDontSee('Moussa');
    }

    public function test_empty_school_renders_without_errors(): void
    {
        $this->actingAs(User::factory()->role(Role::Admin)->create())->get('/admin')
            ->assertOk()
            ->assertSee('Aucune mensualité en retard');
    }
}
