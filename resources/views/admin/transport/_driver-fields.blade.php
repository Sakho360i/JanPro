<label for="{{ $k }}-name">Nom</label>
<input id="{{ $k }}-name" type="text" name="name" maxlength="80" value="{{ $d?->name }}" required>
<label for="{{ $k }}-phone">Téléphone</label>
<input id="{{ $k }}-phone" type="tel" name="phone" maxlength="20" value="{{ $d?->phone }}" placeholder="77 000 00 00">
<label for="{{ $k }}-lic">Fin de validité du permis</label>
<input id="{{ $k }}-lic" type="date" name="license_expires_on" value="{{ $d?->license_expires_on?->toDateString() }}">
