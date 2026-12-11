<div class="card-head">
    <h2>{{ $h['title'] }}</h2>
    @if ($h['custom'])
        <span class="badge paid">Personnalisé</span>
    @else
        <span class="badge wait">Par défaut</span>
    @endif
</div>
