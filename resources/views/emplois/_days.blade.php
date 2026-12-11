{{-- Emploi du temps en liste par jour (écrans mobiles), jour courant déplié. $grid, $mode = classe | enseignant, $todayDay. --}}
@use('App\Services\Timetable\Timetable')
@php($todayDay ??= null)
@php($openDay = $todayDay ?? array_key_first(Timetable::days()))
@foreach (Timetable::visibleDays($grid, true) as $d => $label)
    @php($lessons = collect($grid[$d])->filter(fn ($c) => $c['slot'] && ! $c['hidden']))
    <details @class(['tt-day', 'today' => $d === $todayDay]) @if ($d === $openDay) open @endif>
        <summary><h3>{{ $label }} @if ($d === $todayDay)<span class="badge paid">Aujourd'hui</span>@endif <small class="note">{{ $lessons->sum('span') }} h</small></h3></summary>
        @if ($lessons->isEmpty())
            <p class="note">Pas de cours.</p>
        @else
            <ul>
            @foreach ($lessons as $p => $cell)
                @php($slot = $cell['slot'])
                <li class="c{{ $slot->subject_id % 8 }}">
                    <span class="tt-time">{{ Timetable::range($p, $cell['span']) }}</span>
                    <span>
                        @if ($mode === 'enseignant')
                            <strong>{{ $slot->classroom->name }}</strong> · {{ $slot->subject->name }}
                        @else
                            <strong>{{ $slot->subject->name }}</strong>
                            @if ($slot->teacher) · {{ $slot->teacher->name }} @endif
                        @endif
                        @if ($slot->room)<br><small class="note">{{ $slot->room->name }}</small>@endif
                    </span>
                </li>
            @endforeach
            </ul>
        @endif
    </details>
@endforeach
