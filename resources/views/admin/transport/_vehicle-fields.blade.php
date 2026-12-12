<label for="{{ $k }}-plate">Immatriculation</label>
<input id="{{ $k }}-plate" type="text" name="plate" maxlength="20" value="{{ $v?->plate }}" placeholder="ex. TH-2481-B" required>
<label for="{{ $k }}-name">Description</label>
<input id="{{ $k }}-name" type="text" name="name" maxlength="80" value="{{ $v?->name }}" placeholder="ex. Car 35 places" required>
<label for="{{ $k }}-cap">Nombre de places élèves</label>
<input id="{{ $k }}-cap" type="number" name="capacity" min="1" max="120" value="{{ $v?->capacity }}" required>
<label for="{{ $k }}-ins">Fin de l'assurance</label>
<input id="{{ $k }}-ins" type="date" name="insurance_expires_on" value="{{ $v?->insurance_expires_on?->toDateString() }}">
<label for="{{ $k }}-vt">Prochaine visite technique</label>
<input id="{{ $k }}-vt" type="date" name="inspection_expires_on" value="{{ $v?->inspection_expires_on?->toDateString() }}">
