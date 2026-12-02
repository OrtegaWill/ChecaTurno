@php($field = fn (string $name, $default = null) => old($name, $employee->{$name} ?? $default))
@php($err = fn (string $n) => $errors->has($n) ? 'is-invalid' : '')
<div class="row g-3">
    <div class="col-md-3">
        <label for="employee_code" class="form-label">Número de empleado</label>
        <input id="employee_code" name="employee_code" value="{{ $field('employee_code') }}" inputmode="numeric" maxlength="6" class="form-control {{ $err('employee_code') }}" required @readonly($codeLocked ?? false)>
        @if ($codeLocked ?? false)<div class="form-text">Tiene checadas: ya no se puede cambiar.</div>@endif
        @error('employee_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3"><label for="first_name" class="form-label">Nombre(s)</label>
        <input id="first_name" name="first_name" value="{{ $field('first_name') }}" class="form-control {{ $err('first_name') }}" required>@error('first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="last_name" class="form-label">Primer apellido</label>
        <input id="last_name" name="last_name" value="{{ $field('last_name') }}" class="form-control {{ $err('last_name') }}" required>@error('last_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="second_last_name" class="form-label">Segundo apellido</label>
        <input id="second_last_name" name="second_last_name" value="{{ $field('second_last_name') }}" class="form-control"></div>

    <div class="col-md-3"><label for="hire_date" class="form-label">Fecha de ingreso</label>
        <input id="hire_date" name="hire_date" type="date" value="{{ old('hire_date', $employee->hire_date?->toDateString()) }}" class="form-control {{ $err('hire_date') }}" required>@error('hire_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="status" class="form-label">Estado</label>
        <select id="status" name="status" class="form-select {{ $err('status') }}">
            @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(old('status', $employee->status?->value ?? 'ACTIVE') === $s->value)>{{ $s->label() }}</option>@endforeach
        </select>@error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-3"><label for="termination_date" class="form-label">Fecha de baja</label>
        <input id="termination_date" name="termination_date" type="date" value="{{ old('termination_date', $employee->termination_date?->toDateString()) }}" class="form-control {{ $err('termination_date') }}">
        <div class="form-text">Obligatoria si el estado es Baja.</div>@error('termination_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>

    <div class="col-md-4"><label for="department_id" class="form-label">Departamento</label>
        <select id="department_id" name="department_id" class="form-select"><option value="">—</option>
            @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) old('department_id', $employee->department_id) === (string) $d->id)>{{ $d->name }}</option>@endforeach
        </select></div>
    <div class="col-md-4"><label for="position_id" class="form-label">Puesto</label>
        <select id="position_id" name="position_id" class="form-select"><option value="">—</option>
            @foreach ($positions as $p)<option value="{{ $p->id }}" @selected((string) old('position_id', $employee->position_id) === (string) $p->id)>{{ $p->name }}</option>@endforeach
        </select></div>
    <div class="col-md-4"><label for="supervisor_id" class="form-label">Supervisor</label>
        <select id="supervisor_id" name="supervisor_id" class="form-select {{ $err('supervisor_id') }}"><option value="">—</option>
            @foreach ($supervisors as $s)<option value="{{ $s->id }}" @selected((string) old('supervisor_id', $employee->supervisor_id) === (string) $s->id)>{{ $s->fullName() }}</option>@endforeach
        </select>@error('supervisor_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>

    <div class="col-md-4"><label for="contact_email" class="form-label">Correo de contacto</label>
        <input id="contact_email" name="contact_email" type="email" value="{{ $field('contact_email') }}" class="form-control {{ $err('contact_email') }}">@error('contact_email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-4"><label for="phone" class="form-label">Teléfono</label>
        <input id="phone" name="phone" value="{{ $field('phone') }}" class="form-control"></div>
    <div class="col-12"><label for="notes" class="form-label">Notas</label>
        <textarea id="notes" name="notes" rows="2" class="form-control">{{ $field('notes') }}</textarea></div>
</div>

@if (! $employee->exists || $employee->user === null)
    <hr>
    <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" name="create_account" id="create_account" value="1" @checked(old('create_account')) data-bs-toggle="collapse" data-bs-target="#cuenta">
        <label class="form-check-label" for="create_account">Crear cuenta de acceso al portal (sin cuenta, el empleado solo puede checar)</label>
    </div>
    <div class="collapse {{ old('create_account') ? 'show' : '' }}" id="cuenta">
        <div class="row g-3">
            <div class="col-md-4"><label for="account_email" class="form-label">Correo de acceso</label>
                <input id="account_email" name="account_email" type="email" value="{{ old('account_email') }}" class="form-control {{ $err('account_email') }}" autocomplete="off">@error('account_email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-2"><label for="account_role" class="form-label">Rol</label>
                <select id="account_role" name="account_role" class="form-select {{ $err('account_role') }}">
                    <option value="EMPLOYEE" @selected(old('account_role') === 'EMPLOYEE')>Empleado</option>
                    <option value="SUPERVISOR" @selected(old('account_role') === 'SUPERVISOR')>Supervisor</option>
                </select>@error('account_role')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-3"><label for="account_password" class="form-label">Contraseña (mín. 10)</label>
                <input id="account_password" name="account_password" type="password" class="form-control {{ $err('account_password') }}" autocomplete="new-password">@error('account_password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-3"><label for="account_password_confirmation" class="form-label">Confirmar</label>
                <input id="account_password_confirmation" name="account_password_confirmation" type="password" class="form-control" autocomplete="new-password"></div>
        </div>
    </div>
@else
    <hr><p class="text-muted mb-0">Cuenta de acceso: {{ $employee->user->email }} ({{ $employee->user->roleName()->label() }}).</p>
@endif
