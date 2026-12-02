<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <title>{{ $doc->table->title }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 0 0 6px; font-weight: normal; }
        .meta { margin-bottom: 8px; color: #333; }
        .notice { border: 1px solid #b58900; background: #fdf6e3; padding: 4px 6px; margin-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 2px 4px; text-align: left; vertical-align: top; }
        th { background: #e9ecef; }
        .notes { margin-top: 8px; color: #333; }
    </style>
</head>
<body>
    <h1>{{ $doc->company }}</h1>
    <h2>{{ $doc->table->title }}</h2>
    <div class="meta">Periodo: {{ $doc->period }} · Generado el {{ $doc->generatedAt }} por {{ $doc->generatedBy }}</div>
    @foreach ($doc->table->notices as $notice)<div class="notice">AVISO: {{ $notice }}</div>@endforeach
    <table>
        <thead><tr>@foreach ($doc->table->columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($doc->table->rows as $row)
            <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($doc->table->columns) }}">No hay datos con esos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($doc->table->notes !== [])
        <div class="notes">@foreach ($doc->table->notes as $note)<div>• {{ $note }}</div>@endforeach</div>
    @endif
</body>
</html>
