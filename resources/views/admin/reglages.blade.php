@extends('layouts.staff')
@use('App\Support\Fcfa')
@use('App\Services\Settings\SchoolSettings')

@section('title', "Réglages de l'école · JàngPro")

@php
    $ro = ! $canEdit;
    // Affiche « par défaut : … » sous un champ modifié.
    $default = fn (string $key, ?string $text = null) => $settings->isCustom($key) ? 'Par défaut : '.($text ?? $defaults[$key]) : null;
@endphp

@section('content')
<link rel="stylesheet" href="{{ asset('css/reglages.css') }}">
<div class="top">
    <div>
        <div class="date">{{ config('jangpro.school.name') }}</div>
        <h1>Réglages de l'école</h1>
    </div>
</div>

<p class="note lead-note">Tarifs, horaires et règles appliqués par JàngPro. Les valeurs marquées « par défaut » sont celles du prototype, à confirmer avec l'école.
    @if ($canEdit) Chaque rubrique s'enregistre séparément ; un changement s'applique tout de suite, sans toucher à ce qui a déjà été facturé ou envoyé.
    @else Seule la direction peut les modifier. @endif</p>

@if ($errors->any())
    <div class="errors" role="alert"><strong>Réglages non enregistrés :</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<nav class="settings-toc" aria-label="Rubriques">
    @foreach ($titles as $id => $title)<a href="#{{ $id }}">{{ $title }}</a>@endforeach
</nav>

{{-- En-tête et pied communs à chaque rubrique. --}}
@php
    $head = function (string $id) use ($titles, $settings) {
        $custom = collect(SchoolSettings::SECTIONS[$id])->contains(fn ($k) => $settings->isCustom($k));
        $last = $settings->lastChange($id);

        return ['title' => $titles[$id], 'custom' => $custom, 'last' => $last];
    };
@endphp

{{-- ============ L'école ============ --}}
@php($h = $head('ecole'))
<section class="card setting" id="ecole">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'ecole') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <div class="setting-grid">
            <div>
                <label for="school_name">Nom de l'école</label>
                <input id="school_name" type="text" name="school_name" maxlength="60" value="{{ old('school_name', $v['school.name']) }}" required>
                <p class="hint">Sur les reçus, les bulletins, la page de connexion et le formulaire d'inscription.</p>
            </div>
            <div>
                <label for="school_city">Ville</label>
                <input id="school_city" type="text" name="school_city" maxlength="40" value="{{ old('school_city', $v['school.city']) }}" required>
            </div>
            <div>
                <label for="sms_signature">Signature des SMS</label>
                <input id="sms_signature" type="text" name="sms_signature" maxlength="20" value="{{ old('sms_signature', $v['school.sms_signature']) }}" required>
                <p class="hint">En tête de chaque SMS et WhatsApp : « {{ $v['school.sms_signature'] }} : … ». Sans accent.</p>
            </div>
        </div>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'ecole', 'h' => $h])
    </form>
    @include('admin.reglages._reset', ['id' => 'ecole'])
</section>

{{-- ============ Scolarité ============ --}}
@php($h = $head('scolarite'))
<section class="card setting" id="scolarite">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'scolarite') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <div class="setting-grid">
            <div>
                <label for="due_day">Échéance de la mensualité</label>
                <div class="with-unit"><span>le</span><input id="due_day" type="number" name="due_day" min="1" max="28" value="{{ old('due_day', $v['fees.due_day']) }}" required><span>du mois</span></div>
                <p class="hint">Après ce jour, la mensualité passe « en retard ». Vaut aussi pour le forfait cantine. {{ $default('fees.due_day', 'le '.$defaults['fees.due_day']) }}</p>
            </div>
            <div>
                <label for="first_offset">Première relance</label>
                <div class="with-unit"><span>J+</span><input id="first_offset" type="number" name="first_offset" min="1" max="30" value="{{ old('first_offset', $v['reminders.first_offset']) }}" required><span>WhatsApp</span></div>
                <p class="hint">Jours après l'échéance{{ $v['fees.due_day'] + $v['reminders.first_offset'] <= 28 ? ', soit le '.($v['fees.due_day'] + $v['reminders.first_offset']).' du mois' : '' }}. {{ $default('reminders.first_offset', 'J+'.$defaults['reminders.first_offset']) }}</p>
            </div>
            <div>
                <label for="second_offset">Deuxième relance</label>
                <div class="with-unit"><span>J+</span><input id="second_offset" type="number" name="second_offset" min="2" max="45" value="{{ old('second_offset', $v['reminders.second_offset']) }}" required><span>SMS + appel</span></div>
                <p class="hint">Le secrétariat est invité à appeler le parent. {{ $default('reminders.second_offset', 'J+'.$defaults['reminders.second_offset']) }}</p>
            </div>
            <div>
                <label for="send_at">Heure d'envoi des relances</label>
                <input id="send_at" type="time" name="send_at" value="{{ old('send_at', $v['reminders.send_at']) }}" required>
                <p class="hint">Du lundi au vendredi. {{ $default('reminders.send_at') }}</p>
            </div>
        </div>

        <h3>Mensualités par niveau</h3>
        <p class="hint">Montant facturé chaque mois aux élèves de l'année en cours (et de l'année suivante si elle est déjà préparée). Les mensualités déjà émises ne changent pas.</p>
        @if ($tuition->isEmpty())
            <p class="note">Aucune classe pour l'année en cours.</p>
        @else
            <div class="tuition">
                @foreach ($tuition as $level => $row)
                    <div>
                        <label for="tuition-{{ $loop->index }}">{{ $level }} <small>{{ $row['classes'] }} classe{{ $row['classes'] > 1 ? 's' : '' }}</small></label>
                        <input id="tuition-{{ $loop->index }}" type="number" name="tuition[{{ $level }}]" min="0" max="1000000" step="500" value="{{ old('tuition.'.$level, $row['amount']) }}" required>
                        @if ($row['mixed'])<p class="hint warn-text">Montants différents selon la classe : ils seront alignés.</p>@endif
                    </div>
                @endforeach
            </div>
        @endif
        <p class="hint">Frais d'inscription et de réinscription : <a href="{{ route('admin.registration-fees.edit') }}">grille par niveau</a>.</p>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'scolarite', 'h' => $h, 'resetNote' => 'Les mensualités par niveau ne sont pas remises à zéro.'])
    </form>
    @include('admin.reglages._reset', ['id' => 'scolarite'])
</section>

{{-- ============ Cantine ============ --}}
@php($h = $head('cantine'))
<section class="card setting" id="cantine">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'cantine') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <div class="setting-grid">
            @foreach (['elementaire' => 'Élémentaire', 'college' => 'Collège', 'lycee' => 'Lycée'] as $cycle => $label)
                <div>
                    <label for="price-{{ $cycle }}">Forfait mensuel · {{ $label }}</label>
                    <div class="with-unit"><input id="price-{{ $cycle }}" type="number" name="price[{{ $cycle }}]" min="0" max="500000" step="500" value="{{ old('price.'.$cycle, $v['canteen.price.'.$cycle]) }}" required><span>FCFA</span></div>
                    <p class="hint">{{ $default('canteen.price.'.$cycle, Fcfa::format($defaults['canteen.price.'.$cycle])) }}</p>
                </div>
            @endforeach
        </div>
        <p class="hint">Facturé en entier chaque mois, sans prorata. S'applique à la prochaine facturation (le 1er du mois).</p>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'cantine', 'h' => $h])
    </form>
    @include('admin.reglages._reset', ['id' => 'cantine'])
</section>

{{-- ============ Horaires ============ --}}
@php($h = $head('horaires'))
<section class="card setting" id="horaires">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'horaires') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <p class="hint">Créneaux d'une heure utilisés par les emplois du temps. Changer une heure ne déplace aucun cours : chaque séance garde son créneau.</p>
        <table class="periods">
            <thead><tr><th>Créneau</th><th>Début</th><th>Fin</th><th></th></tr></thead>
            <tbody>
            @foreach ($v['hours.periods'] as $n => $p)
                <tr>
                    <td class="strong">{{ $loop->iteration }} <span class="note">{{ config("emplois.periods.$n.half") === 'matin' ? 'matin' : 'après-midi' }}</span></td>
                    <td><label class="sr-only" for="p{{ $n }}-start">Début du créneau {{ $loop->iteration }}</label>
                        <input id="p{{ $n }}-start" type="time" name="periods[{{ $n }}][start]" value="{{ old("periods.$n.start", $p['start']) }}" required></td>
                    <td><label class="sr-only" for="p{{ $n }}-end">Fin du créneau {{ $loop->iteration }}</label>
                        <input id="p{{ $n }}-end" type="time" name="periods[{{ $n }}][end]" value="{{ old("periods.$n.end", $p['end']) }}" required></td>
                    <td class="note">{{ config("emplois.breaks.$n") }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="setting-grid">
            <div>
                <span class="label">Samedi matin</span>
                <div class="choices">
                    <label><input type="radio" name="saturday" value="facultatif" @checked(old('saturday', $v['hours.saturday']) === 'facultatif')> Facultatif : ouvert aux cours selon les besoins</label>
                    <label><input type="radio" name="saturday" value="ferme" @checked(old('saturday', $v['hours.saturday']) === 'ferme')> Fermé : pas de cours le samedi</label>
                </div>
                <p class="hint">Le cahier de textes suit le même choix. {{ $default('hours.saturday') }}</p>
            </div>
            <div>
                <span class="label">Mercredi après-midi</span>
                <div class="choices">
                    <input type="hidden" name="wednesday_off" value="0">
                    <label><input type="checkbox" name="wednesday_off" value="1" @checked(old('wednesday_off', $v['hours.wednesday_off']))> Libre, pas de cours</label>
                </div>
            </div>
        </div>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'horaires', 'h' => $h])
    </form>
    @include('admin.reglages._reset', ['id' => 'horaires'])
</section>

{{-- ============ Notes ============ --}}
@php($h = $head('notes'))
@php($apps = old('appreciations', $v['grades.appreciations']))
@php($ments = old('mentions', $v['grades.mentions']))
<section class="card setting" id="notes">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'notes') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <div class="setting-grid">
            <div>
                <label for="weight_devoir">Poids des devoirs</label>
                <input id="weight_devoir" type="number" name="weight_devoir" min="0" max="10" value="{{ old('weight_devoir', $v['grades.weights']['devoir']) }}" required>
            </div>
            <div>
                <label for="weight_composition">Poids de la composition</label>
                <input id="weight_composition" type="number" name="weight_composition" min="0" max="10" value="{{ old('weight_composition', $v['grades.weights']['composition']) }}" required>
            </div>
            <p class="hint span-2">Moyenne d'une matière = (moyenne des devoirs × poids + composition × poids) ÷ somme des poids. Avec 1 et 1 : (devoirs + composition) ÷ 2.</p>
        </div>

        <div class="grid-2 scales">
            <div>
                <h3>Appréciations</h3>
                <p class="hint">À partir de la moyenne indiquée, sur 20. Videz une ligne pour la supprimer.</p>
                <table>
                    <thead><tr><th>Dès</th><th>Appréciation</th></tr></thead>
                    <tbody>
                    @for ($i = 0; $i < max(8, count($apps) + 1); $i++)
                        <tr>
                            <td><label class="sr-only" for="app-{{ $i }}-min">Seuil {{ $i + 1 }}</label>
                                <input id="app-{{ $i }}-min" class="short" type="number" name="appreciations[{{ $i }}][min]" min="0" max="20" value="{{ $apps[$i]['min'] ?? '' }}"></td>
                            <td><label class="sr-only" for="app-{{ $i }}-label">Appréciation {{ $i + 1 }}</label>
                                <input id="app-{{ $i }}-label" type="text" name="appreciations[{{ $i }}][label]" maxlength="30" value="{{ $apps[$i]['label'] ?? '' }}"></td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
            <div>
                <h3>Distinctions du conseil de classe</h3>
                <p class="hint">Sur le bulletin, à partir de la moyenne générale indiquée.</p>
                <table>
                    <thead><tr><th>Dès</th><th>Distinction</th></tr></thead>
                    <tbody>
                    @for ($i = 0; $i < max(4, count($ments) + 1); $i++)
                        <tr>
                            <td><label class="sr-only" for="men-{{ $i }}-min">Seuil {{ $i + 1 }}</label>
                                <input id="men-{{ $i }}-min" class="short" type="number" name="mentions[{{ $i }}][min]" min="1" max="20" value="{{ $ments[$i]['min'] ?? '' }}"></td>
                            <td><label class="sr-only" for="men-{{ $i }}-label">Distinction {{ $i + 1 }}</label>
                                <input id="men-{{ $i }}-label" type="text" name="mentions[{{ $i }}][label]" maxlength="30" value="{{ $ments[$i]['label'] ?? '' }}"></td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
        </div>
        <p class="hint">Les bulletins déjà validés restent tels quels ; les autres sont recalculés avec ces règles.</p>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'notes', 'h' => $h])
    </form>
    @include('admin.reglages._reset', ['id' => 'notes'])
</section>

{{-- ============ Messages ============ --}}
@php($h = $head('messages'))
<section class="card setting" id="messages">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'messages') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <div class="setting-grid">
            <div>
                <label for="sms_max_segments">Longueur maximale d'un SMS</label>
                <div class="with-unit"><input id="sms_max_segments" type="number" name="sms_max_segments" min="1" max="4" value="{{ old('sms_max_segments', $v['sms.max_segments']) }}" required><span>SMS (160 caractères chacun)</span></div>
                <p class="hint">Un message plus long est refusé : chaque SMS supplémentaire est facturé. {{ $default('sms.max_segments') }}</p>
            </div>
        </div>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'messages', 'h' => $h])
    </form>
    @include('admin.reglages._reset', ['id' => 'messages'])
</section>

{{-- ============ Cahier de textes ============ --}}
@php($h = $head('cahier'))
<section class="card setting" id="cahier">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'cahier') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <div class="setting-grid">
            <div>
                <label for="late_entry_days">Rattrapage d'une séance oubliée</label>
                <div class="with-unit"><input id="late_entry_days" type="number" name="late_entry_days" min="0" max="60" value="{{ old('late_entry_days', $v['logbook.late_entry_days']) }}" required><span>jours</span></div>
                <p class="hint">Au-delà, l'enseignant doit passer par la direction. {{ $default('logbook.late_entry_days') }}</p>
            </div>
            <div>
                <label for="parent_horizon_days">Devoirs visibles par les parents</label>
                <div class="with-unit"><input id="parent_horizon_days" type="number" name="parent_horizon_days" min="1" max="60" value="{{ old('parent_horizon_days', $v['logbook.parent_horizon_days']) }}" required><span>prochains jours</span></div>
                <p class="hint">{{ $default('logbook.parent_horizon_days') }}</p>
            </div>
            <div>
                <label for="stale_after_days">Alerte « matière en retard »</label>
                <div class="with-unit"><input id="stale_after_days" type="number" name="stale_after_days" min="1" max="60" value="{{ old('stale_after_days', $v['logbook.stale_after_days']) }}" required><span>jours sans séance</span></div>
                <p class="hint">{{ $default('logbook.stale_after_days') }}</p>
            </div>
        </div>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'cahier', 'h' => $h])
    </form>
    @include('admin.reglages._reset', ['id' => 'cahier'])
</section>

{{-- ============ Inscriptions ============ --}}
@php($h = $head('inscriptions'))
<section class="card setting" id="inscriptions">
    @include('admin.reglages._head', ['h' => $h])
    <form method="POST" action="{{ route('admin.reglages.update', 'inscriptions') }}">
        @csrf @method('PUT')
        <fieldset @disabled($ro)>
        <div class="setting-grid">
            <div>
                <label for="fee_due_days">Délai de paiement des frais d'inscription</label>
                <div class="with-unit"><input id="fee_due_days" type="number" name="fee_due_days" min="1" max="90" value="{{ old('fee_due_days', $v['enrolment.fee_due_days']) }}" required><span>jours après la validation</span></div>
                <p class="hint">{{ $default('enrolment.fee_due_days') }}</p>
            </div>
            <div>
                <span class="label">Montants des frais</span>
                <p class="hint">Fixés par année et par niveau dans la <a href="{{ route('admin.registration-fees.edit') }}">grille des frais d'inscription</a>.</p>
            </div>
        </div>
        </fieldset>
        @include('admin.reglages._foot', ['id' => 'inscriptions', 'h' => $h])
    </form>
    @include('admin.reglages._reset', ['id' => 'inscriptions'])
</section>
@endsection
