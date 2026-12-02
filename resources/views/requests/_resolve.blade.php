<form method="POST" action="{{ $approve }}" class="d-inline">@csrf<button class="btn btn-sm btn-success">Aprobar</button></form>
<form method="POST" action="{{ $reject }}" class="d-inline-flex gap-1 ms-1">@csrf
    <input name="comment" class="form-control form-control-sm" placeholder="Motivo del rechazo" aria-label="Motivo del rechazo" maxlength="500" required>
    <button class="btn btn-sm btn-outline-danger">Rechazar</button>
</form>
