<ul class="nav flex-column">
    @foreach (config('navigation') as $item)
        @continue(! auth()->user()->can($item['permission']))
        @continue(isset($item['not_for']) && auth()->user()->can($item['not_for']))
        <li class="nav-item">
            @isset($item['route'])
                <a class="nav-link text-white {{ request()->routeIs($item['route']) && (! isset($item['params']) || request()->route('type') === $item['params']['type']) ? 'fw-bold' : '' }}" href="{{ route($item['route'], $item['params'] ?? []) }}">{{ $item['label'] }}</a>
            @else
                <span class="nav-link text-secondary" title="Disponible en la Fase {{ $item['phase'] }}">{{ $item['label'] }} <small>(Fase {{ $item['phase'] }})</small></span>
            @endisset
        </li>
    @endforeach
</ul>
