{{--
    Grille hebdomadaire. Paramètres :
    $grid (Timetable::grid), $mode = classe | enseignant | salle,
    $hideEmptyOptional (facultatif) = masquer le samedi s'il est vide,
    $cellUrl (facultatif) = fn (jour, créneau) => URL de saisie,
    $todayDay (facultatif), $selected (facultatif) = [jour, créneau].
--}}
@use('App\Services\Timetable\Timetable')
@php($days = Timetable::visibleDays($grid, $hideEmptyOptional ?? false))
@php($breaks = config('emplois.breaks', []))
@php($cellUrl ??= null)
@php($todayDay ??= null)
@php($selected ??= null)
<div class="tt-wrap">
<table class="tt">
    <thead>
        <tr>
            <th class="tt-hour"><span class="sr-only">Horaire</span></th>
            @foreach ($days as $d => $label)
                <th scope="col" @class(['today' => $d === $todayDay, 'optional' => Timetable::isOptional($d)])>{{ $label }}@if (Timetable::isOptional($d))<small class="tt-opt">facultatif</small>@endif</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
    @foreach (Timetable::periods() as $p => $def)
        <tr>
            <th scope="row" class="tt-hour">{{ Timetable::hour($def['start']) }}<small>{{ Timetable::hour($def['end']) }}</small></th>
            @foreach ($days as $d => $label)
                @php($cell = $grid[$d][$p])
                @continue($cell['hidden'])
                @php($slot = $cell['slot'])
                @php($isSelected = $selected && $selected[0] === $d && $selected[1] === $p)
                @if (! $cell['open'])
                    <td class="tt-closed"><span class="sr-only">{{ $label }} : </span>Pas de cours</td>
                @elseif ($slot)
                    <td rowspan="{{ $cell['span'] }}" @class(['tt-lesson', 'c'.($slot->subject_id % 8), 'today' => $d === $todayDay, 'selected' => $isSelected])>
                        @if ($cellUrl)<a href="{{ $cellUrl($d, $p) }}" aria-label="Modifier : {{ $label }}, {{ Timetable::range($p, $cell['span']) }}">@endif
                        @if ($mode === 'classe')
                            <strong>{{ $slot->subject->name }}</strong>
                            @if ($slot->teacher)<span>{{ $slot->teacher->name }}</span>@else<span class="tt-warn">Enseignant à affecter</span>@endif
                            @if ($slot->room)<small>{{ $slot->room->name }}</small>@endif
                        @elseif ($mode === 'enseignant')
                            <strong>{{ $slot->classroom->name }}</strong>
                            <span>{{ $slot->subject->name }}</span>
                            @if ($slot->room)<small>{{ $slot->room->name }}</small>@endif
                        @else
                            <strong>{{ $slot->classroom->name }}</strong>
                            <span>{{ $slot->subject->name }}</span>
                            <small>{{ $slot->teacher?->name ?? 'Enseignant à affecter' }}</small>
                        @endif
                        @if ($cellUrl)</a>@endif
                    </td>
                @else
                    <td @class(['tt-free', 'today' => $d === $todayDay, 'selected' => $isSelected])>
                        @if ($cellUrl)<a href="{{ $cellUrl($d, $p) }}" aria-label="Placer un cours : {{ $label }}, {{ Timetable::range($p) }}">+</a>@endif
                    </td>
                @endif
            @endforeach
        </tr>
        @isset($breaks[$p])
            <tr class="tt-break"><td colspan="{{ count($days) + 1 }}">{{ $breaks[$p] }}</td></tr>
        @endisset
    @endforeach
    </tbody>
</table>
</div>
