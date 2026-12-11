{{-- Zone de saisie commune : texte, message vocal facultatif, canal externe (école seulement). --}}
@php($noAccount = isset($guardian) && $guardian && $guardian->user_id === null)
<label for="body">Message</label>
<textarea id="body" name="body" rows="5" maxlength="2000" @unless ($isParent) data-sms-counter="body" @endunless data-sms-max="{{ $smsMax }}">{{ old('body') }}</textarea>
@if (! $isParent)
    <p class="note tight sms-count" aria-live="polite" data-sms-output="body" hidden></p>
@endif
@error('body') <p class="error">{{ $message }}</p> @enderror

<details class="vocal" @if ($errors->has('audio')) open @endif>
    <summary>🎤 Ajouter un message vocal (facultatif)</summary>
    <p class="note tight">Enregistrez-vous avec le dictaphone du téléphone, puis choisissez le fichier. Sur un téléphone, le bouton peut ouvrir directement l'enregistreur.</p>
    <input type="file" name="audio" accept="audio/*" capture>
    @error('audio') <p class="error">{{ $message }}</p> @enderror
</details>

@unless ($isParent)
    <fieldset class="segmented">
        <legend>Prévenir aussi le parent par</legend>
        @if (! $noAccount)
            <input type="radio" id="also-none" name="also" value="" @checked(old('also', '') === '')><label for="also-none">App seulement</label>
        @endif
        <input type="radio" id="also-sms" name="also" value="sms" @checked(old('also') === 'sms' || ($noAccount && old('also') === null))><label for="also-sms">+ SMS</label>
        <input type="radio" id="also-wa" name="also" value="whatsapp" @checked(old('also') === 'whatsapp')><label for="also-wa">+ WhatsApp</label>
    </fieldset>
    @if ($noAccount)
        <p class="note tight">Ce parent n'a pas encore l'application : votre texte lui est envoyé par SMS ou WhatsApp. Faites court (2 SMS au plus). Il répondra par téléphone.</p>
    @else
        <p class="note tight">Le SMS ou WhatsApp ne contient qu'une alerte (« vous avez un message, ouvrez JàngPro ») : le contenu reste dans l'application.</p>
    @endif
@endunless
