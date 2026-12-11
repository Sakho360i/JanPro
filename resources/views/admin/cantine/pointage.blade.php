@extends('layouts.mobile')

@section('title', 'Pointage '.$classroom->name.' · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/cantine.css') }}">
<p><a href="{{ route('admin.cantine.pointage', ['date' => $day->toDateString()]) }}">‹ Toutes les classes</a></p>
<h1>Cantine · {{ $classroom->name }}</h1>
<p class="date">{{ ucfirst($day->locale('fr')->isoFormat('dddd D MMMM')) }} · {{ $students->count() }} inscrit(s)</p>

@include('admin.cantine._menu', ['menu' => $menu])

<form method="POST" action="{{ route('admin.cantine.pointage.save', $classroom) }}">
    @csrf
    <input type="hidden" name="date" value="{{ $day->toDateString() }}">
    <ul class="meals">
        @foreach ($students as $s)
            @php($absent = $s->attendanceRecords->first()?->status?->value === 'absent')
            @php($allergies = $s->canteenSubscriptions->first()?->allergies)
            @php($clash = $allergies && $menu?->allergens ? collect(preg_split('/[,;]+/', mb_strtolower($menu->allergens)))->map(fn ($a) => trim($a))->filter()->first(fn ($a) => str_contains(mb_strtolower($allergies), $a)) : null)
            <li>
                <input type="checkbox" id="m-{{ $s->id }}" name="served[]" value="{{ $s->id }}" @checked(old('served') ? in_array($s->id, old('served')) : $s->canteenMeals->isNotEmpty())>
                <label for="m-{{ $s->id }}" @class(['meal-row', 'absent' => $absent])>
                    <span>
                        <strong>{{ $s->last_name }}</strong> {{ $s->first_name }}
                        @if ($absent) <span class="badge late">Absent·e à l'appel</span> @endif
                        @if ($allergies) <span class="allergen">Allergie : {{ $allergies }}</span> @endif
                        @if ($clash) <span class="badge late">Attention : le menu du jour contient {{ $clash }}</span> @endif
                    </span>
                    <span class="tick" aria-hidden="true"></span>
                </label>
            </li>
        @endforeach
    </ul>
    @if ($errors->any()) <p class="error">{{ $errors->first() }}</p> @endif
    <div class="meals-foot">
        <button class="btn primary block" type="submit">Enregistrer le pointage</button>
        <p class="note tight">Cochez les élèves qui ont mangé. Un élève décoché n'est pas compté.</p>
    </div>
</form>
@endsection
