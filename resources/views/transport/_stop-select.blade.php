{{-- Choix d'un arrêt, groupé par ligne, avec places restantes et tarif aller-retour. --}}
@use('App\Enums\TransportDirection')
@use('App\Models\TransportStop')
@use('App\Services\Transport\TransportInvoicer')
@use('App\Support\Fcfa')
<label for="{{ $id }}">Arrêt</label>
<select id="{{ $id }}" name="transport_stop_id" required>
    <option value="">Choisir un arrêt…</option>
    @foreach ($lines as $l)
        @php($left = $l->capacity() - ($riders[$l->id] ?? 0))
        <optgroup label="{{ $l->name }}{{ $l->capacity() ? ' · '.max(0, $left).' place(s) libre(s)' : '' }}">
            @foreach ($l->stops as $s)
                <option value="{{ $s->id }}">{{ $s->name }} · {{ TransportStop::hm($s->morning_time) }} / {{ TransportStop::hm($s->evening_time) }} · {{ Fcfa::format(TransportInvoicer::price($s->zone, TransportDirection::AllerRetour)) }} F</option>
            @endforeach
        </optgroup>
    @endforeach
</select>
