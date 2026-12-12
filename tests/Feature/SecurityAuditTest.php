<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Classroom;
use App\Models\Conversation;
use App\Models\Guardian;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Audit de sécurité (décembre 2026) : vérifications transversales, sur toutes les routes
 * et tous les modules, pour qu'une nouvelle page ne puisse pas ouvrir une brèche sans que
 * les tests ne le signalent.
 */
class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Les balayages de routes envoient des centaines de requêtes d'affilée.
        config(['securite.rate.user' => 100000, 'securite.rate.guest' => 100000]);
    }

    /** Pages ouvertes sans compte, et uniquement celles-ci. */
    private const PUBLIC_ROUTES = [
        'login', 'appli', 'inscription.create', 'inscription.store', 'inscription.merci',
        'invitation.show', 'invitation.store',
    ];

    /** Rôles autorisés selon le début de l'adresse (le reste est filtré par les policies). */
    private const PREFIX_ROLES = [
        'admin' => [Role::Admin, Role::Secretariat],
        'enseignant' => [Role::Enseignant],
        'parent' => [Role::Parent],
        'transport' => [Role::Accompagnateur, Role::Admin, Role::Secretariat],
    ];

    private function parentOf(Student ...$children): User
    {
        $user = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make();
        $guardian->user_id = $user->id;
        $guardian->save();
        $guardian->students()->attach(collect($children)->pluck('id'));

        return $user;
    }

    /** Vrai fichier temporaire : le type est lu dans le contenu, pas déduit du nom. */
    private function realUpload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'audit');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** Champs valides du formulaire public d'inscription. */
    private function enrolmentForm(array $documents): array
    {
        Classroom::factory()->create(['name' => 'CP A', 'level' => 'CP']);

        return [
            'jeton' => Crypt::encryptString((string) (now()->getTimestamp() - 60)),
            'school_year_id' => SchoolYear::current()->id,
            'desired_level' => 'CP',
            'first_name' => 'Awa', 'last_name' => 'Diop', 'birth_date' => '2020-05-14', 'gender' => 'F',
            'guardian_first_name' => 'Fatou', 'guardian_last_name' => 'Diop', 'relationship' => 'mère',
            'guardian_phone' => '77 123 45 67', 'guardian_email' => 'fatou@example.test',
            'consentement' => '1',
            'documents' => $documents,
        ];
    }

    /** Routes de l'application (hors routes internes de Laravel). */
    private function appRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $r) => $r->getName() && ! str_starts_with($r->uri(), '_')
                && ! in_array($r->getName(), ['storage.local', 'storage.local.upload'], true)
                && $r->uri() !== 'up')
            ->values()->all();
    }

    /** Adresse concrète d'une route : chaque paramètre reçoit l'identifiant 1. */
    private function concreteUri(RouteDefinition $route): string
    {
        return '/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/');
    }

    public function test_every_private_page_requires_login(): void
    {
        $checked = 0;
        foreach ($this->appRoutes() as $route) {
            if (in_array($route->getName(), self::PUBLIC_ROUTES, true)) {
                continue;
            }
            $this->assertContains('auth', $route->gatherMiddleware(), "La route {$route->getName()} n'exige pas de connexion.");
            $checked++;
        }
        $this->assertGreaterThan(100, $checked);
    }

    public function test_every_admin_teacher_and_parent_page_checks_the_role(): void
    {
        foreach ($this->appRoutes() as $route) {
            $first = explode('/', $route->uri())[0];
            if (! isset(self::PREFIX_ROLES[$first])) {
                continue;
            }
            $roleMiddleware = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'role:'));
            $this->assertNotNull($roleMiddleware, "La route {$route->getName()} ne vérifie pas le rôle.");

            $allowed = explode(',', substr($roleMiddleware, 5));
            foreach (Role::cases() as $role) {
                if (! in_array($role, self::PREFIX_ROLES[$first], true)) {
                    $this->assertNotContains($role->value, $allowed, "La route {$route->getName()} est ouverte au rôle {$role->value}.");
                }
            }
        }
    }

    public function test_other_roles_are_refused_on_every_admin_teacher_and_parent_page(): void
    {
        Classroom::factory()->create();
        $users = collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => User::factory()->role($r)->create()]);

        foreach ($this->appRoutes() as $route) {
            $first = explode('/', $route->uri())[0];
            if (! isset(self::PREFIX_ROLES[$first])) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            foreach (Role::cases() as $role) {
                if (in_array($role, self::PREFIX_ROLES[$first], true)) {
                    continue;
                }
                cache()->flush(); // les limites « throttle:10,1 » des routes sont comptées par compte, toutes routes confondues
                $status = $this->actingAs($users[$role->value])->call($method, $this->concreteUri($route))->getStatusCode();
                $this->assertContains($status, [403, 404], "{$method} {$route->uri()} répond {$status} au rôle {$role->value}.");
            }
        }
    }

    public function test_guest_requests_never_reach_private_data(): void
    {
        foreach ($this->appRoutes() as $route) {
            if (in_array($route->getName(), self::PUBLIC_ROUTES, true)) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $response = $this->call($method, $this->concreteUri($route));
            $this->assertTrue(
                $response->isRedirect(route('login')) || in_array($response->getStatusCode(), [401, 404], true),
                "{$method} {$route->uri()} répond {$response->getStatusCode()} sans connexion."
            );
        }
    }

    public function test_forms_are_protected_against_csrf(): void
    {
        $this->assertContains(PreventRequestForgery::class, app(Kernel::class)->getMiddlewareGroups()['web']);

        // Laravel coupe cette protection pendant les tests : on la rallume pour ce test.
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $admin = User::factory()->role(Role::Admin)->create();

        // Formulaire envoyé depuis un autre site, sans le jeton de la page : refusé.
        $this->actingAs($admin)->withHeader('Sec-Fetch-Site', 'cross-site')
            ->post(route('admin.annonces.store'), ['title' => 'Piège', 'body' => 'x'])
            ->assertStatus(419);
        $this->actingAs($admin)->post(route('admin.annonces.store'), ['title' => 'Piège', 'body' => 'x'])
            ->assertStatus(419);
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_deactivated_account_is_logged_out_on_its_next_request(): void
    {
        $child = Student::factory()->create();
        $parent = $this->parentOf($child);
        $this->actingAs($parent)->get(route('students.show', $child))->assertOk();

        // L'école désactive le compte (départ, litige…) pendant que la session est ouverte.
        $parent->is_active = false;
        $parent->save();

        $this->get(route('students.show', $child))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('messages.index'))->assertRedirect(route('login'));
    }

    public function test_security_headers_include_hsts_and_strict_csp_over_https(): void
    {
        $response = $this->get('https://localhost/connexion');

        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    public function test_password_spraying_from_one_address_is_stopped(): void
    {
        RateLimiter::clear('connexion-ip|127.0.0.1');
        for ($i = 0; $i < 100; $i++) {
            RateLimiter::hit('connexion-ip|127.0.0.1', 3600);
        }
        $user = User::factory()->role(Role::Admin)->create();

        // Même le bon mot de passe est refusé tant que l'adresse est bloquée.
        $this->post('/connexion', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sql_injection_in_search_does_not_widen_results(): void
    {
        $mine = Student::factory()->create(['first_name' => 'Awa', 'last_name' => 'Diop']);
        $other = Student::factory()->create(['first_name' => 'Fatou', 'last_name' => 'Ndiaye']);
        $parent = $this->parentOf($mine);

        foreach (["' OR '1'='1", "%' OR 1=1 --", '%', '_', '" OR ""="', '1; DROP TABLE students'] as $payload) {
            $this->actingAs($parent)->get(route('messages.create', ['q' => $payload]))
                ->assertOk()->assertDontSee('Fatou');
        }
        $this->assertDatabaseHas('students', ['id' => $other->id]);

        $teacher = User::factory()->role(Role::Enseignant)->create();
        $this->actingAs($teacher)->get('/eleves?q='.urlencode("' OR 1=1 --"))->assertOk()->assertDontSee('Fatou');
    }

    public function test_script_in_a_message_is_shown_as_text(): void
    {
        $child = Student::factory()->create();
        $parent = $this->parentOf($child);

        $this->actingAs($parent)->post(route('messages.store'), [
            'student' => $child->id,
            'to' => 'direction',
            'subject' => '<img src=x onerror=alert(1)>',
            'body' => "<script>alert('pirate')</script>\nligne 2",
        ])->assertRedirect();

        $conversation = Conversation::firstOrFail();
        $page = $this->actingAs($parent)->get(route('messages.show', $conversation))->assertOk()->getContent();

        $this->assertStringNotContainsString("<script>alert('pirate')</script>", $page);
        $this->assertStringContainsString('&lt;script&gt;', $page);
        $this->assertStringNotContainsString('<img src=x', $page);
    }

    public function test_a_php_script_disguised_as_a_voice_message_is_refused(): void
    {
        Storage::fake('local');
        $child = Student::factory()->create();
        $parent = $this->parentOf($child);

        $script = $this->realUpload('vocal.mp3', '<?php system($_GET["c"]); ?>');

        $this->actingAs($parent)->post(route('messages.store'), [
            'student' => $child->id, 'to' => 'direction', 'subject' => 'Test', 'audio' => $script,
        ])->assertSessionHasErrors('audio');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_web_page_disguised_as_a_photo_is_refused_on_the_public_form(): void
    {
        Storage::fake('local');

        $this->post(route('inscription.store'), $this->enrolmentForm([
            'photo' => $this->realUpload('photo.jpg', '<html><script>alert(1)</script></html>'),
        ]))->assertSessionHasErrors('documents.photo');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_booby_trapped_image_header_is_refused(): void
    {
        Storage::fake('local');

        // Début de JPEG suivi de code : passe un simple contrôle de type, mais n'est pas une image.
        $this->post(route('inscription.store'), $this->enrolmentForm([
            'photo' => $this->realUpload('photo.jpg', "\xFF\xD8\xFF\xE0<?php system('id'); ?>"),
        ]))->assertSessionHasErrors('documents.photo');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_hidden_code_after_a_real_photo_is_removed_before_storage(): void
    {
        Storage::fake('local');
        $png = UploadedFile::fake()->image('photo.png', 40, 40);
        file_put_contents($png->getRealPath(), '<?php system($_GET["c"]); ?>', FILE_APPEND);

        $this->post(route('inscription.store'), $this->enrolmentForm(['photo' => $this->realUpload('photo.png', file_get_contents($png->getRealPath()))]))
            ->assertSessionHasNoErrors();

        $files = Storage::disk('local')->allFiles();
        $this->assertCount(1, $files);
        $stored = Storage::disk('local')->get($files[0]);
        $this->assertStringStartsWith("\x89PNG", $stored);
        $this->assertStringNotContainsString('<?php', $stored);
    }

    public function test_uploads_are_stored_outside_the_public_folder(): void
    {
        foreach (['messages.audio.disk', 'inscriptions.uploads.disk'] as $key) {
            $root = config('filesystems.disks.'.config($key).'.root');
            $this->assertStringStartsWith(storage_path('app/private'), $root, "$key ne doit pas être servi en direct.");
        }
        $this->assertFileDoesNotExist(public_path('storage'));
    }

    public function test_debug_mode_is_off_in_the_online_demo(): void
    {
        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $this->assertStringContainsString('APP_DEBUG=false', $dockerfile);
        $this->assertStringContainsString('SESSION_SECURE_COOKIE=true', $dockerfile);
        $this->assertStringNotContainsString('demo-copak-2026', file_get_contents(base_path('render.yaml')));
    }
}
