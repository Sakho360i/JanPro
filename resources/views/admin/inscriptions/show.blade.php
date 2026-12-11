@extends('layouts.staff')
@use('App\Support\Fcfa')
@use('App\Enums\EnrolmentType')

@section('title', $application->reference.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/inscriptions.css') }}">
<div class="top">
    <div>
        <div class="date"><a href="{{ route('admin.inscriptions.index') }}">Dossiers d'inscription</a> · {{ $application->reference }}</div>
        <h1>{{ $application->full_name }}</h1>
    </div>
    <span class="badge {{ $application->status->badge() }}">{{ $application->status->label() }}</span>
</div>

@if ($errors->any())
    <div class="errors" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="grid-2">
    <div class="stack">
        <section class="card">
            <h2>Demande</h2>
            <dl class="dl">
                <dt>Type</dt><dd>{{ $application->type->label() }} · {{ $application->source->label() }}</dd>
                <dt>Année, niveau</dt><dd>{{ $application->schoolYear->label }} · {{ $application->desired_level }}</dd>
                <dt>Reçue le</dt><dd>{{ $application->created_at->format('d/m/Y à H:i') }}</dd>
                <dt>Élève</dt><dd>{{ $application->full_name }}, {{ $application->gender === 'F' ? 'fille' : 'garçon' }},
                    né{{ $application->gender === 'F' ? 'e' : '' }} le {{ $application->birth_date?->format('d/m/Y') }}</dd>
                @if ($application->student)
                    <dt>Fiche élève</dt><dd><a href="{{ route('students.show', $application->student) }}">{{ $application->student->matricule }}</a>
                        {{ $application->student->classroom ? '· actuellement en '.$application->student->classroom->name : '' }}</dd>
                @endif
                @if ($application->previous_school)
                    <dt>Établissement actuel</dt><dd>{{ $application->previous_school }}</dd>
                @endif
                <dt>Tuteur</dt><dd>{{ $application->guardian_name }} ({{ $application->relationship }})</dd>
                <dt>Téléphone</dt><dd>{{ $application->guardian_phone }}</dd>
                <dt>E-mail</dt><dd>{{ $application->guardian_email ?? '—' }}</dd>
                @if ($application->message)
                    <dt>Message</dt><dd>{{ $application->message }}</dd>
                @endif
            </dl>
        </section>

        <section class="card">
            <h2>Pièces jointes</h2>
            @forelse ($application->documents as $doc)
                <p><a href="{{ route('admin.inscriptions.document', [$application, $doc]) }}">{{ $doc->kind->label() }}</a>
                    <span class="note">{{ $doc->original_name }} · {{ number_format($doc->size / 1024, 0, ',', ' ') }} Ko</span></p>
            @empty
                <p class="note">Aucune pièce jointe. Les pièces peuvent être apportées au secrétariat.</p>
            @endforelse
        </section>
    </div>

    <section class="card decision">
        @if ($application->isPending())
            <h2>Décision</h2>
            @foreach ($similarStudents as $s)
                <div class="warn">Un élève du même nom existe déjà : <a href="{{ route('students.show', $s) }}">{{ $s->full_name }}</a>
                    ({{ $s->matricule }}{{ $s->classroom ? ', '.$s->classroom->name : '' }}, né{{ $s->gender === 'F' ? 'e' : '' }} le {{ $s->birth_date?->format('d/m/Y') }}).
                    S'il s'agit du même enfant, refusez ce dossier et faites une réinscription.</div>
            @endforeach

            <form method="POST" action="{{ route('admin.inscriptions.approve', $application) }}">
                @csrf
                <label for="classroom_id">Classe ({{ $application->schoolYear->label }})</label>
                <select id="classroom_id" name="classroom_id" required>
                    @foreach ($classrooms as $c)
                        @php($count = $c->students_count + ($planned[$c->id] ?? 0))
                        <option value="{{ $c->id }}" @selected((int) old('classroom_id', $suggested?->id) === $c->id)>{{ $c->name }} · {{ $count }} élève{{ $count > 1 ? 's' : '' }}</option>
                    @endforeach
                </select>
                @unless ($application->schoolYear->is_current)
                    <p class="hint">Année à venir : l'élève rejoindra cette classe à la rentrée (commande <code>jangpro:rentree</code>).</p>
                @endunless

                <fieldset class="choices">
                    <legend class="sr-only">Tuteur</legend>
                    <label>Tuteur</label>
                    @php($default = old('guardian', $application->guardian_id ?? 'nouveau'))
                    @foreach ($guardians->when($application->guardian, fn ($g) => $g->push($application->guardian))->unique('id') as $g)
                        <label><input type="radio" name="guardian" value="{{ $g->id }}" @checked((string) $default === (string) $g->id)>
                            <span>Rattacher à <strong>{{ $g->first_name }} {{ $g->last_name }}</strong> ({{ $g->phone }}{{ $g->user ? ', compte '.$g->user->email : ', sans compte' }})
                                @if ($g->students->isNotEmpty()) · parent de {{ $g->students->map(fn ($s) => $s->first_name.($s->classroom ? ' ('.$s->classroom->name.')' : ''))->implode(', ') }} @endif
                            </span></label>
                    @endforeach
                    <label><input type="radio" name="guardian" value="nouveau" @checked($default === 'nouveau')>
                        <span>Créer un nouveau tuteur : {{ $application->guardian_name }}, {{ $application->guardian_phone }}</span></label>
                </fieldset>
                @if ($guardians->isNotEmpty() && $application->type === EnrolmentType::Nouvelle)
                    <p class="hint">Même téléphone ou même e-mail qu'un tuteur connu : vérifiez avec la famille avant de rattacher, le tuteur verra alors cet enfant dans son espace.</p>
                @endif

                <label for="guardian_email">E-mail du compte parent (créé si le tuteur n'en a pas)</label>
                <input id="guardian_email" name="guardian_email" type="email" value="{{ old('guardian_email', $application->guardian_email) }}" maxlength="255">

                <label for="fee_amount">{{ $application->type === EnrolmentType::Nouvelle ? "Frais d'inscription" : 'Frais de réinscription' }} (FCFA)</label>
                <input id="fee_amount" name="fee_amount" type="number" min="0" max="5000000" step="500" required value="{{ old('fee_amount', $feeAmount) }}">
                <p class="hint">Montant prévu pour la {{ $application->desired_level }} en {{ $application->schoolYear->label }} :
                    {{ Fcfa::format($feeAmount) }} FCFA. Modifiable pour ce dossier (fratrie, bourse…) ; 0 = pas de frais.
                    @if (auth()->user()->hasRole(\App\Enums\Role::Admin)) <a href="{{ route('admin.registration-fees.edit', ['annee' => $application->school_year_id]) }}">Modifier la grille</a> @endif</p>

                <p class="note tight">À la validation : {{ $application->type === EnrolmentType::Nouvelle ? 'fiche élève et matricule créés, ' : '' }}tuteur rattaché,
                    frais ajoutés au guichet (à payer sous {{ config('inscriptions.fee_due_days') }} jours), SMS au tuteur (simulation).</p>
                <p><button class="btn primary" type="submit">Valider l'inscription</button></p>
            </form>

            <form method="POST" action="{{ route('admin.inscriptions.refuse', $application) }}">
                @csrf
                <label for="decision_note">Motif du refus (interne)</label>
                <textarea id="decision_note" name="decision_note" maxlength="500" required>{{ old('decision_note') }}</textarea>
                <label class="check"><input type="checkbox" name="notify" value="1" checked> <span>Prévenir le tuteur par SMS (sans le motif)</span></label>
                <p><button class="btn danger" type="submit">Refuser le dossier</button></p>
            </form>
        @else
            <h2>Décision</h2>
            <dl class="dl">
                <dt>Statut</dt><dd>{{ $application->status->label() }} le {{ $application->reviewed_at?->format('d/m/Y') }} par {{ $application->reviewer?->name ?? '—' }}</dd>
                @if ($application->classroom)
                    <dt>Classe</dt><dd>{{ $application->classroom->name }} ({{ $application->schoolYear->label }})
                        {{ $application->applied_at ? '' : '· effective à la rentrée' }}</dd>
                @endif
                @if ($application->fee)
                    <dt>Frais d'inscription</dt><dd>{{ Fcfa::format($application->fee->amount) }} FCFA ·
                        @if ($application->fee->isPaid()) <span class="badge paid">Payés</span>
                        @else reste {{ Fcfa::format($application->fee->balance()) }} FCFA, échéance {{ $application->fee->due_on->format('d/m/Y') }}
                            · <a href="{{ route('admin.payments.index', ['eleve' => $application->student?->matricule]) }}">Encaisser au guichet</a>
                        @endif
                    </dd>
                @endif
                @if ($application->decision_note)
                    <dt>Motif</dt><dd>{{ $application->decision_note }}</dd>
                @endif
            </dl>
        @endif
    </section>
</div>
@endsection
