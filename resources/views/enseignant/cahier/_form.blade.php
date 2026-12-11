{{-- Champs d'une séance du cahier de textes ($entry facultatif, $kinds, $today). --}}
@php($entry = $entry ?? null)
<label for="held_on">Date de la séance</label>
<input type="date" id="held_on" name="held_on" required max="{{ $today->toDateString() }}" value="{{ old('held_on', $entry?->held_on->toDateString() ?? $today->toDateString()) }}">
@error('held_on')<p class="error">{{ $message }}</p>@enderror

<label for="title">Titre de la séance</label>
<input type="text" id="title" name="title" required maxlength="120" placeholder="ex. Les fractions décimales" value="{{ old('title', $entry?->title) }}">
@error('title')<p class="error">{{ $message }}</p>@enderror

<label for="content">Contenu (facultatif)</label>
<textarea id="content" name="content" rows="3" maxlength="2000" placeholder="Notions vues, exercices faits en classe…">{{ old('content', $entry?->content) }}</textarea>
@error('content')<p class="error">{{ $message }}</p>@enderror

<fieldset class="homework-fields">
    <legend>Travail à faire (facultatif)</legend>
    <div class="segmented three">
        @foreach ($kinds as $k)
            <input type="radio" id="kind-{{ $k->value }}" name="homework_kind" value="{{ $k->value }}" @checked(old('homework_kind', $entry?->homework_kind?->value) === $k->value)>
            <label for="kind-{{ $k->value }}">{{ $k->label() }}</label>
        @endforeach
    </div>
    @error('homework_kind')<p class="error">{{ $message }}</p>@enderror

    <label for="homework">Consigne</label>
    <textarea id="homework" name="homework" rows="2" maxlength="1000" placeholder="ex. Exercices 3 et 4 page 52">{{ old('homework', $entry?->homework) }}</textarea>
    @error('homework')<p class="error">{{ $message }}</p>@enderror

    <label for="homework_due_on">Pour le</label>
    <input type="date" id="homework_due_on" name="homework_due_on" value="{{ old('homework_due_on', $entry?->homework_due_on?->toDateString()) }}">
    @error('homework_due_on')<p class="error">{{ $message }}</p>@enderror
</fieldset>
