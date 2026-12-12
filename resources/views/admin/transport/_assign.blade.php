<label for="veh">Véhicule</label>
<select id="veh" name="vehicle_id">
    <option value="">— aucun —</option>
    @foreach ($vehicles as $v)
        <option value="{{ $v->id }}" @selected((int) old('vehicle_id', $line?->vehicle_id) === $v->id)>{{ $v->plate }} · {{ $v->name }} ({{ $v->capacity }} places)</option>
    @endforeach
</select>
<label for="drv">Chauffeur</label>
<select id="drv" name="driver_id">
    <option value="">— aucun —</option>
    @foreach ($drivers as $d)
        <option value="{{ $d->id }}" @selected((int) old('driver_id', $line?->driver_id) === $d->id)>{{ $d->name }}</option>
    @endforeach
</select>
<label for="att">Accompagnateur (pointe les élèves)</label>
<select id="att" name="attendant_id">
    <option value="">— aucun —</option>
    @foreach ($attendants as $u)
        <option value="{{ $u->id }}" @selected((int) old('attendant_id', $line?->attendant_id) === $u->id)>{{ $u->name }}</option>
    @endforeach
</select>
