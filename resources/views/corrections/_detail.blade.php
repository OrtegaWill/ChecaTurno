@if ($c->record)
    Checada #{{ $c->record->id }} ({{ $c->record->event_type->label() }}, {{ \App\Support\CompanyTime::toLocal($c->record->recorded_at)->format('H:i') }})
@endif
@if ($c->correction_type->createsRecord() && $c->proposed_recorded_at)
    {{ $c->record ? '→' : 'Nueva:' }} {{ $c->proposed_event_type?->label() }} a las {{ \App\Support\CompanyTime::toLocal($c->proposed_recorded_at)->format('d/m/Y H:i') }}
@endif
