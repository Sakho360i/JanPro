{{-- Champs communs : formulaire public et « + Nouvelle inscription » du secrétariat. --}}
@if ($errors->any())
    <div class="errors" role="alert">
        Le formulaire contient des erreurs :
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<fieldset class="card">
    <legend>Inscription souhaitée</legend>
    <div class="fields">
        <div>
            <label for="school_year_id">Année scolaire</label>
            <select id="school_year_id" name="school_year_id" required>
                @foreach ($years as $year)
                    <option value="{{ $year->id }}" @selected((int) old('school_year_id', $years->last()?->id) === $year->id)>{{ $year->label }}{{ $year->is_current ? ' (en cours)' : '' }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="desired_level">Classe souhaitée</label>
            <select id="desired_level" name="desired_level" required>
                <option value="">Choisir…</option>
                @foreach ($levels as $level)
                    <option value="{{ $level }}" @selected(old('desired_level') === $level)>{{ $level }}</option>
                @endforeach
            </select>
        </div>
    </div>
</fieldset>

<fieldset class="card">
    <legend>Élève</legend>
    <div class="fields">
        <div>
            <label for="first_name">Prénom</label>
            <input id="first_name" name="first_name" type="text" value="{{ old('first_name') }}" required maxlength="80" autocomplete="off">
        </div>
        <div>
            <label for="last_name">Nom</label>
            <input id="last_name" name="last_name" type="text" value="{{ old('last_name') }}" required maxlength="80" autocomplete="off">
        </div>
        <div>
            <label for="birth_date">Date de naissance</label>
            <input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date') }}" required>
        </div>
        <div>
            <label for="gender">Sexe</label>
            <select id="gender" name="gender" required>
                <option value="">Choisir…</option>
                <option value="F" @selected(old('gender') === 'F')>Fille</option>
                <option value="M" @selected(old('gender') === 'M')>Garçon</option>
            </select>
        </div>
        <div class="wide">
            <label for="previous_school">Établissement fréquenté cette année (facultatif)</label>
            <input id="previous_school" name="previous_school" type="text" value="{{ old('previous_school') }}" maxlength="120">
        </div>
    </div>
</fieldset>

<fieldset class="card">
    <legend>Parent ou tuteur</legend>
    <div class="fields">
        <div>
            <label for="guardian_first_name">Prénom</label>
            <input id="guardian_first_name" name="guardian_first_name" type="text" value="{{ old('guardian_first_name') }}" required maxlength="80" autocomplete="given-name">
        </div>
        <div>
            <label for="guardian_last_name">Nom</label>
            <input id="guardian_last_name" name="guardian_last_name" type="text" value="{{ old('guardian_last_name') }}" required maxlength="80" autocomplete="family-name">
        </div>
        <div>
            <label for="relationship">Lien avec l'élève</label>
            <select id="relationship" name="relationship" required>
                @foreach (['mère' => 'Mère', 'père' => 'Père', 'tuteur' => 'Tuteur', 'tutrice' => 'Tutrice', 'autre' => 'Autre'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('relationship') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="guardian_phone">Téléphone</label>
            <input id="guardian_phone" name="guardian_phone" type="tel" value="{{ old('guardian_phone') }}" required maxlength="25" placeholder="77 123 45 67" autocomplete="tel">
        </div>
        <div class="wide">
            <label for="guardian_email">E-mail{{ $emailRequired ? '' : ' (facultatif)' }}</label>
            <input id="guardian_email" name="guardian_email" type="email" value="{{ old('guardian_email') }}" @required($emailRequired) maxlength="255" autocomplete="email">
            <div class="hint">Sert d'identifiant pour l'espace parent, créé si l'inscription est validée.</div>
        </div>
    </div>
</fieldset>

<fieldset class="card">
    <legend>Pièces jointes (facultatif)</legend>
    <p class="hint">PDF, JPEG ou PNG, {{ (int) (config('inscriptions.uploads.max_kb') / 1024) }} Mo au plus par fichier. Vous pouvez aussi les apporter au secrétariat.</p>
    <div class="fields">
        @foreach ($documentKinds as $kind)
            <div>
                <label for="doc-{{ $kind->value }}">{{ $kind->label() }}</label>
                <input id="doc-{{ $kind->value }}" name="documents[{{ $kind->value }}]" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
            </div>
        @endforeach
    </div>
</fieldset>

<fieldset class="card">
    <legend>Message (facultatif)</legend>
    <label for="message" class="sr-only">Message</label>
    <textarea id="message" name="message" maxlength="1000">{{ old('message') }}</textarea>
</fieldset>
