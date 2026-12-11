@if ($menu)
    <div class="card menu-card">
        <p class="kicker">Menu du jour</p>
        @if ($menu->starter) <p class="tight">{{ $menu->starter }}</p> @endif
        <p class="dish">{{ $menu->main }}</p>
        @if ($menu->dessert) <p class="tight">{{ $menu->dessert }}</p> @endif
        @if ($menu->allergens) <p class="allergen">Contient : {{ $menu->allergens }}</p> @endif
    </div>
@endif
