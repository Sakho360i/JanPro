@extends('layouts.staff')
@use('App\Support\Fcfa')
@use('App\Enums\PaymentMethod')

@section('title', 'Tableau de bord · JàngPro')

@section('content')
@php
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->replaceMatches('/\s*\(.*\)/', '');
    // Graphique « Mensualités » : échelle arrondie à la dizaine supérieure.
    $maxBar = max(10, (int) ceil(max(array_merge([1], array_column($months, 'paid'), array_column($months, 'late'))) / 10) * 10);
    $chartW = 520; $chartH = 210; $left = 40; $bottom = 182; $top = 14;
    $plotH = $bottom - $top;
    $slot = ($chartW - $left - 10) / max(1, count($months));
    // Anneau « Moyens de paiement ».
    $ring = 2 * M_PI * 54;
    $colors = ['wave' => '#1e88e5', 'orange_money' => '#f59e0b', 'especes' => '#22a06b'];
    $topMethod = collect($methods)->sortByDesc('percent')->first();
@endphp

<section class="hero" aria-labelledby="hello">
    <div class="hero-text">
        <div class="pills">
            <span class="date-pill"><x-icon name="calendar" size="16"/>{{ ucfirst($today->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</span>
            <a @class(['todo-pill', 'none' => $pendingEnrolments === 0]) href="{{ route('admin.inscriptions.index') }}"><x-icon name="folder" size="16"/>{{ $pendingEnrolments }} pré-inscription{{ $pendingEnrolments > 1 ? 's' : '' }} en attente</a>
        </div>
        <h1 id="hello">Bonjour, {{ $firstName }} <span class="wave-hand" aria-hidden="true">👋</span></h1>
        <p class="lead">Bienvenue sur votre espace de gestion scolaire JàngPro</p>
        <p class="motto">« Ensemble, construisons l'avenir de nos élèves »</p>
    </div>
    @include('admin.partials.hero-art')
</section>

<section class="kpis" aria-label="Indicateurs du jour">
    <div class="card kpi k-green">
        <span class="kpi-icon"><x-icon name="users" size="24"/></span>
        <div>
            <div class="label">Élèves inscrits</div>
            <div class="value">{{ Fcfa::format($enrolment['total']) }}</div>
            <div class="sub good">↑ +{{ $enrolment['since_start'] }} depuis la rentrée</div>
        </div>
    </div>
    <div class="card kpi k-yellow">
        <span class="kpi-icon"><x-icon name="calendar" size="24"/></span>
        <div>
            <div class="label">Présents aujourd'hui</div>
            <div class="value">{{ $attendance['rate'] !== null ? $attendance['rate'].' %' : '—' }}</div>
            <div class="sub warn">
                @if ($attendance['recorded'] > 0)
                    {{ $attendance['absent'] }} absents, {{ $attendance['late'] }} retards
                @else
                    Aucun appel saisi aujourd'hui
                @endif
            </div>
        </div>
    </div>
    <div class="card kpi k-green">
        <span class="kpi-icon"><x-icon name="coins" size="24"/></span>
        <div>
            <div class="label">Encaissé en {{ $today->locale('fr')->isoFormat('MMMM') }}</div>
            <div class="value">{{ Fcfa::short($collection['collected']) }}</div>
            <progress value="{{ $collection['rate'] }}" max="100">{{ $collection['rate'] }} %</progress>
            <div class="sub">{{ $collection['rate'] }} % des {{ Fcfa::short($collection['expected']) }} FCFA attendus</div>
        </div>
    </div>
    <div @class(['card', 'kpi', 'k-red', 'alert' => $late['families'] > 0])>
        <span class="kpi-icon"><x-icon name="family" size="24"/></span>
        <div>
            <div class="label">Familles en retard</div>
            <div class="value">{{ $late['families'] }}</div>
            <div class="sub">↓ {{ Fcfa::short($late['amount']) }} FCFA à relancer</div>
        </div>
    </div>
</section>

<div class="dash-grid">
    <section class="card chart-card" aria-labelledby="fees-title">
        <div class="card-head">
            <h2 id="fees-title">Mensualités en retard</h2>
            <a class="see-all" href="{{ route('admin.payments.index', ['statut' => 'retard']) }}">Voir tout <x-icon name="arrow-right" size="15"/></a>
        </div>
        <div class="legend">
            <span><i class="sw sw-green"></i>À jour</span>
            <span><i class="sw sw-yellow"></i>En retard</span>
            <span class="callout">{{ $late['families'] }} familles<br><small>({{ Fcfa::short($late['amount']) }} FCFA)</small></span>
        </div>
        <svg class="bars" viewBox="0 0 {{ $chartW }} {{ $chartH }}" role="img" aria-label="Nombre d'élèves à jour et en retard de paiement, par mois">
            @for ($i = 0; $i <= 4; $i++)
                @php $y = $bottom - $plotH * $i / 4; @endphp
                <line x1="{{ $left }}" x2="{{ $chartW - 6 }}" y1="{{ $y }}" y2="{{ $y }}" stroke="#ece7dc" stroke-width="1"/>
                <text x="{{ $left - 8 }}" y="{{ $y + 4 }}" text-anchor="end" font-size="11" fill="#6b6b66">{{ (int) ($maxBar * $i / 4) }}</text>
            @endfor
            @foreach ($months as $i => $m)
                @php
                    $cx = $left + $slot * ($i + 0.5);
                    $hp = $plotH * $m['paid'] / $maxBar;
                    $hl = $plotH * $m['late'] / $maxBar;
                @endphp
                <rect x="{{ $cx - 22 }}" y="{{ $bottom - $hp }}" width="20" height="{{ max(0, $hp) }}" rx="3" fill="#15803d"><title>{{ $m['label'] }} : {{ $m['paid'] }} à jour</title></rect>
                <rect x="{{ $cx + 2 }}" y="{{ $bottom - $hl }}" width="20" height="{{ max(0, $hl) }}" rx="3" fill="#f5b800"><title>{{ $m['label'] }} : {{ $m['late'] }} en retard</title></rect>
                <text x="{{ $cx }}" y="{{ $bottom + 18 }}" text-anchor="middle" font-size="12" fill="#3d3d3a">{{ $m['label'] }}</text>
            @endforeach
        </svg>
        <p class="note">Nombre d'élèves par mois ; le mois en cours ne compte que les mensualités échues.</p>
    </section>

    <section class="card methods-card" aria-labelledby="methods-title">
        <div class="card-head">
            <h2 id="methods-title">Moyens de paiement</h2>
            <a class="see-all" href="{{ route('admin.payments.index') }}">Voir détails <x-icon name="arrow-right" size="15"/></a>
        </div>
        <div class="donut-wrap">
            <svg class="donut" viewBox="0 0 140 140" role="img" aria-label="Répartition des encaissements du mois par moyen de paiement">
                <circle cx="70" cy="70" r="54" fill="none" stroke="#eef0ec" stroke-width="20"/>
                @php $offset = 0; @endphp
                @foreach ($methods as $m)
                    @if ($m['percent'] > 0)
                        @php $len = $ring * $m['percent'] / 100; @endphp
                        <circle cx="70" cy="70" r="54" fill="none" stroke="{{ $colors[$m['method']->value] ?? '#999' }}" stroke-width="20"
                                stroke-dasharray="{{ round($len, 2) }} {{ round($ring - $len, 2) }}" stroke-dashoffset="{{ round(-$offset, 2) }}" transform="rotate(-90 70 70)"/>
                        @php $offset += $len; @endphp
                    @endif
                @endforeach
                <text x="70" y="70" text-anchor="middle" font-size="22" font-weight="800" fill="#123a2c">{{ $topMethod['percent'] ?? 0 }} %</text>
                <text x="70" y="90" text-anchor="middle" font-size="12" font-weight="600" fill="#3d3d3a">{{ $topMethod ? ($topMethod['method'] === PaymentMethod::Especes ? 'Espèces' : $topMethod['method']->label()) : '' }}</text>
            </svg>
            <ul class="donut-legend">
                @foreach ($methods as $m)
                    <li><i class="dot-{{ $m['method']->value }}"></i><span>{{ $m['method'] === PaymentMethod::Especes ? 'Espèces' : $m['method']->label() }}</span><strong>{{ $m['percent'] }} %</strong></li>
                @endforeach
            </ul>
        </div>
        <p class="note">Encaissements du mois, en montant.</p>
    </section>

    <section class="card activity" aria-labelledby="activity-title">
        <div class="card-head">
            <h2 id="activity-title"><x-icon name="clock" size="20"/> Activités récentes</h2>
            <a class="see-all" href="{{ route('admin.envois') }}">Voir tout <x-icon name="arrow-right" size="15"/></a>
        </div>
        @if ($activity->isEmpty())
            <p class="note">Aucune activité récente.</p>
        @else
            <ol class="timeline">
                @foreach ($activity as $event)
                    <li class="ev-{{ $event['kind'] }}">
                        <span class="when">{{ $event['at']->locale('fr')->diffForHumans() }}</span>
                        <span>{{ $event['text'] }}</span>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    <nav class="quick" aria-label="Raccourcis">
        <a class="tile t-green" href="{{ route('admin.inscriptions.create') }}"><x-icon name="user-plus" size="30"/>Nouvelle inscription</a>
        <a class="tile t-yellow" href="{{ route('admin.annonces.create') }}"><x-icon name="send" size="30"/>Envoyer un message</a>
        <a class="tile t-mint" href="{{ route('admin.notes.index') }}"><x-icon name="report" size="30"/>Voir les bulletins</a>
        <a class="tile t-mint" href="{{ route('admin.cantine.index') }}"><x-icon name="utensils" size="30"/>Gérer la cantine</a>
    </nav>
</div>

<section class="card late-list" aria-labelledby="late-title">
    <div class="card-head">
        <h2 id="late-title">Retards les plus anciens</h2>
        <span class="note">5 plus anciens retards sur {{ $late['families'] }} famille(s)</span>
    </div>
    @if ($lateStudents->isEmpty())
        <p class="note">Aucune mensualité en retard.</p>
    @else
    <div class="table-scroll">
    <table>
        <thead>
            <tr><th>Élève</th><th>Classe</th><th>Tuteur</th><th class="num">Montant dû</th><th class="num">Retard</th><th class="num">Action</th></tr>
        </thead>
        <tbody>
        @foreach ($lateStudents as $row)
            <tr>
                <td class="strong"><a href="{{ route('students.show', $row['student']) }}">{{ $row['student']->full_name }}</a></td>
                <td>{{ $row['student']->classroom?->name }}</td>
                <td>{{ $row['student']->guardians->first()?->phone ?? '—' }}</td>
                <td class="num">{{ Fcfa::format($row['balance']) }}</td>
                <td class="num">{{ $row['days_late'] }} j</td>
                <td class="num">
                    <form method="POST" action="{{ route('admin.fees.remind', $row['fee']) }}">
                        @csrf
                        <button class="btn small" type="submit">Relancer</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</section>

<section class="features" aria-label="JàngPro en bref">
    <div><x-icon name="rocket" size="28"/><span>Une plateforme moderne et intuitive</span></div>
    <div><x-icon name="devices" size="28"/><span>Sur ordinateur, tablette et téléphone</span></div>
    <div><x-icon name="shield" size="28"/><span>Données des élèves protégées</span></div>
    <div><x-icon name="headset" size="28"/><span>Une équipe pour vous accompagner</span></div>
</section>

<p class="note">Données fictives de démonstration. Aucune relance ni aucun paiement réel n'est envoyé.</p>
@endsection
