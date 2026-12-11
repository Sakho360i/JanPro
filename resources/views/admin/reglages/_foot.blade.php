<div class="setting-foot">
    <span class="note">
        @if ($h['last'])
            Modifié le {{ $h['last']['at']->locale('fr')->isoFormat('D MMMM YYYY [à] H[ h ]mm') }}@if ($h['last']['by']) par {{ $h['last']['by'] }}@endif.
        @else
            Valeurs du prototype, à confirmer avec l'école.
        @endif
    </span>
    @if ($canEdit)
        <span class="setting-actions">
            @if ($h['custom'])
                <button class="btn" type="submit" form="reset-{{ $id }}" title="{{ $resetNote ?? '' }}">Revenir aux valeurs par défaut</button>
            @endif
            <button class="btn primary" type="submit">Enregistrer</button>
        </span>
    @else
        <span class="note">Modifiable par la direction.</span>
    @endif
</div>
