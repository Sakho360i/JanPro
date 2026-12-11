<?php

namespace App\Services\Enrolment;

use App\Enums\EnrolmentDocumentKind;
use App\Enums\EnrolmentSource;
use App\Enums\EnrolmentStatus;
use App\Enums\EnrolmentType;
use App\Models\EnrolmentApplication;
use App\Models\Guardian;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Support\ImageSanitizer;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Enregistre un dossier (formulaire public, guichet ou espace parent) et ses pièces jointes. */
class ApplicationIntake
{
    public function __construct(private SchoolYears $years) {}

    /** Règles communes au formulaire public et au formulaire du secrétariat. */
    public function rules(bool $emailRequired): array
    {
        $upload = ['nullable', 'file', 'max:'.config('inscriptions.uploads.max_kb'), 'mimes:'.implode(',', config('inscriptions.uploads.mimes')),
            // Une « photo » doit être une vraie image : un fichier piégé avec un en-tête d'image est refusé.
            function (string $attribute, mixed $file, \Closure $fail) {
                if ($file instanceof UploadedFile && in_array($file->getMimeType(), ImageSanitizer::MIMES, true)
                    && ! ImageSanitizer::isDecodable($file->getRealPath())) {
                    $fail('Image illisible ou abîmée : envoyez une autre photo ou un PDF.');
                }
            },
        ];

        return [
            'school_year_id' => ['required', 'integer', Rule::in($this->years->open()->pluck('id')->all())],
            'desired_level' => ['required', 'string', Rule::in($this->years->levels())],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'birth_date' => ['required', 'date', 'before:today', 'after:'.now()->subYears(25)->toDateString()],
            'gender' => ['required', Rule::in(['F', 'M'])],
            'previous_school' => ['nullable', 'string', 'max:120'],
            'guardian_first_name' => ['required', 'string', 'max:80'],
            'guardian_last_name' => ['required', 'string', 'max:80'],
            'relationship' => ['required', Rule::in(['mère', 'père', 'tuteur', 'tutrice', 'autre'])],
            'guardian_phone' => ['required', 'string', 'max:25'],
            'guardian_email' => [$emailRequired ? 'required' : 'nullable', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:1000'],
            'documents' => ['nullable', 'array'],
            'documents.acte_naissance' => $upload,
            'documents.bulletin' => $upload,
            'documents.photo' => $upload,
        ];
    }

    public function attributes(): array
    {
        return [
            'school_year_id' => 'année scolaire', 'desired_level' => 'niveau souhaité',
            'first_name' => "prénom de l'élève", 'last_name' => "nom de l'élève", 'birth_date' => 'date de naissance',
            'gender' => 'sexe', 'previous_school' => 'établissement précédent',
            'guardian_first_name' => 'prénom du tuteur', 'guardian_last_name' => 'nom du tuteur', 'relationship' => 'lien avec l\'élève',
            'guardian_phone' => 'téléphone', 'guardian_email' => 'e-mail', 'message' => 'message',
            'documents.acte_naissance' => 'extrait de naissance', 'documents.bulletin' => 'bulletin', 'documents.photo' => 'photo',
        ];
    }

    /** Normalise le téléphone (format « 77 123 45 67 ») ou refuse le formulaire. */
    public function prepare(array $data): array
    {
        $phone = Phone::normalize($data['guardian_phone'] ?? null);
        if (! $phone) {
            throw ValidationException::withMessages(['guardian_phone' => 'Numéro sénégalais attendu, par exemple 77 123 45 67.']);
        }

        return ['guardian_phone' => $phone] + $data;
    }

    /** Dossier identique déjà en attente (même élève, même année) : on ne le duplique pas. */
    public function duplicateOf(array $data): ?EnrolmentApplication
    {
        return EnrolmentApplication::pending()
            ->where('school_year_id', $data['school_year_id'])
            ->whereRaw('lower(first_name) = ?', [Str::lower(trim($data['first_name']))])
            ->whereRaw('lower(last_name) = ?', [Str::lower(trim($data['last_name']))])
            ->whereDate('birth_date', $data['birth_date'])
            ->first();
    }

    /**
     * @param  array<string, UploadedFile>  $files
     */
    public function create(array $data, EnrolmentSource $source, array $files = [], ?User $by = null, ?string $ip = null): EnrolmentApplication
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($data, $source, $files, $by, $ip, &$stored) {
                $application = new EnrolmentApplication([
                    ...collect($data)->only((new EnrolmentApplication)->getFillable())->all(),
                    'first_name' => trim($data['first_name']),
                    'last_name' => trim($data['last_name']),
                    'guardian_email' => isset($data['guardian_email']) ? Str::lower(trim($data['guardian_email'])) : null,
                ]);
                $application->type = EnrolmentType::Nouvelle;
                $application->source = $source;
                $application->status = EnrolmentStatus::EnAttente;
                $application->created_by = $by?->id;
                $application->ip_hash = $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
                $application->reference = 'TMP-'.Str::random(12);
                $application->save();
                $application->reference = $this->reference($application);
                $application->save();

                foreach (EnrolmentDocumentKind::cases() as $kind) {
                    $file = $files[$kind->value] ?? null;
                    if ($file instanceof UploadedFile && $file->isValid()) {
                        $stored[] = $this->storeDocument($application, $kind, $file);
                    }
                }

                return $application;
            });
        } catch (\Throwable $e) {
            // Transaction annulée : on ne laisse pas de fichiers orphelins.
            Storage::disk(config('inscriptions.uploads.disk'))->delete($stored);
            throw $e;
        }
    }

    /** Dossier de réinscription d'un élève déjà inscrit, pré-rempli depuis sa fiche. */
    public function reenrol(Student $student, SchoolYear $year, string $level, EnrolmentSource $source, ?User $by = null): EnrolmentApplication
    {
        $student->loadMissing('guardians.user');
        $guardian = $student->primaryGuardian();

        $application = new EnrolmentApplication([
            'school_year_id' => $year->id,
            'desired_level' => $level,
            'first_name' => $student->first_name,
            'last_name' => $student->last_name,
            'birth_date' => $student->birth_date,
            'gender' => $student->gender,
            'guardian_first_name' => $guardian?->first_name ?? '—',
            'guardian_last_name' => $guardian?->last_name ?? '—',
            'guardian_phone' => $guardian?->phone ?? '—',
            'guardian_email' => $guardian?->user?->email,
            'relationship' => $guardian?->pivot->relationship ?? 'autre',
        ]);
        $application->type = EnrolmentType::Reinscription;
        $application->source = $source;
        $application->status = EnrolmentStatus::EnAttente;
        $application->student_id = $student->id;
        $application->guardian_id = $guardian?->id;
        $application->created_by = $by?->id;
        $application->reference = 'TMP-'.Str::random(12);
        $application->save();
        $application->reference = $this->reference($application);
        $application->save();

        return $application;
    }

    /** Dossier de réinscription déjà ouvert (en attente ou validé) pour cet élève et cette année. */
    public function existingReenrolment(Student $student, SchoolYear $year): ?EnrolmentApplication
    {
        return EnrolmentApplication::where('student_id', $student->id)
            ->where('school_year_id', $year->id)
            ->where('status', '!=', EnrolmentStatus::Refusee->value)
            ->latest('id')
            ->first();
    }

    /** Tuteurs déjà connus qui correspondent au dossier (même téléphone ou même e-mail). */
    public function matchingGuardians(EnrolmentApplication $application)
    {
        return Guardian::query()
            ->with(['user', 'students.classroom'])
            ->where(function ($q) use ($application) {
                $q->where('phone', $application->guardian_phone);
                if ($application->guardian_email) {
                    $q->orWhereHas('user', fn ($u) => $u->where('email', $application->guardian_email));
                }
            })
            ->limit(5)
            ->get();
    }

    private function reference(EnrolmentApplication $application): string
    {
        return sprintf('INS-%s-%05d', $application->created_at->format('y'), $application->id);
    }

    private function storeDocument(EnrolmentApplication $application, EnrolmentDocumentKind $kind, UploadedFile $file): string
    {
        $disk = config('inscriptions.uploads.disk');
        // Photos réécrites : plus de code caché ni de position GPS dans le fichier gardé.
        if (in_array($file->getMimeType(), ImageSanitizer::MIMES, true) && ! ImageSanitizer::reencode($file->getRealPath())) {
            throw ValidationException::withMessages(['documents.'.$kind->value => 'Image illisible ou abîmée : envoyez une autre photo ou un PDF.']);
        }
        // Nom aléatoire et extension déduite du contenu, jamais du nom envoyé.
        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $path = $file->storeAs('inscriptions/'.$application->id, Str::random(40).'.'.$extension, $disk);

        $name = Str::limit(preg_replace('/[^\pL\pN._ -]+/u', '_', $file->getClientOriginalName()) ?: 'piece', 110, '');

        $application->documents()->create([
            'kind' => $kind,
            'original_name' => $name,
            'path' => $path,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ]);

        return $path;
    }
}
