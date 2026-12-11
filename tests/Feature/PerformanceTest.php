<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoGradesSeeder;
use Database\Seeders\DemoSchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Garde-fous pour une grande école (3 000 élèves) : le nombre de requêtes SQL des
 * pages de la direction ne doit pas grandir avec le nombre d'élèves ou de classes.
 * Avant correction : 2 409 requêtes pour le tableau de bord, 410 pour le suivi des notes.
 */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 08:30:00');
        $this->seed([DemoSchoolSeeder::class, DemoGradesSeeder::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function queriesFor(string $url): int
    {
        $director = User::where('email', 'directeur@copak.test')->first();
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $this->actingAs($director)->get($url)->assertOk();

        return $count;
    }

    public function test_dashboard_does_not_query_each_unpaid_fee(): void
    {
        $this->assertLessThan(40, $this->queriesFor('/admin'));
    }

    public function test_results_overview_does_not_query_each_classroom(): void
    {
        $this->assertLessThan(30, $this->queriesFor('/admin/notes'));
    }

    public function test_payments_list_stays_a_handful_of_queries(): void
    {
        $this->assertLessThan(30, $this->queriesFor('/admin/paiements'));
    }

    public function test_student_search_ignores_case(): void
    {
        $director = User::where('email', 'directeur@copak.test')->first();
        $this->actingAs($director)->get('/eleves?q=ndiaye')->assertOk()->assertSee('Awa');
        $this->actingAs($director)->get('/admin/paiements?q=NDIAYE')->assertOk()->assertSee('Awa');
    }
}
