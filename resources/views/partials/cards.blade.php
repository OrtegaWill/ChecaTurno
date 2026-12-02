<div class="row g-3 mb-4">
    @foreach ($cards as $card)
        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card h-100 border-{{ $card['variant'] }}" data-card="{{ $card['key'] }}">
                <div class="card-body">
                    <div class="text-muted small">{{ $card['title'] }}</div>
                    <div class="ct-card-value">{{ $card['value'] }}</div>
                    <div class="small text-muted">{{ $card['hint'] }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>
