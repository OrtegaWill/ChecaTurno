<?php

return [
    'accepted' => 'Debes aceptar :attribute.',
    'boolean' => 'El campo :attribute debe ser verdadero o falso.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña actual es incorrecta.',
    'date' => ':attribute no es una fecha válida.',
    'different' => ':attribute y :other deben ser diferentes.',
    'email' => ':attribute debe ser un correo electrónico válido.',
    'enum' => 'El valor de :attribute no es válido.',
    'exists' => 'El valor de :attribute no es válido.',
    'integer' => ':attribute debe ser un número entero.',
    'max' => [
        'string' => ':attribute no debe tener más de :max caracteres.',
        'numeric' => ':attribute no debe ser mayor que :max.',
    ],
    'min' => [
        'string' => ':attribute debe tener al menos :min caracteres.',
        'numeric' => ':attribute debe ser al menos :min.',
    ],
    'required' => 'El campo :attribute es obligatorio.',
    'string' => ':attribute debe ser texto.',
    'unique' => ':attribute ya está registrado.',
    'password' => [
        'letters' => ':attribute debe incluir al menos una letra.',
        'mixed' => ':attribute debe incluir mayúsculas y minúsculas.',
        'numbers' => ':attribute debe incluir al menos un número.',
        'symbols' => ':attribute debe incluir al menos un símbolo.',
        'uncompromised' => 'Esa contraseña apareció en una filtración de datos. Elige otra.',
    ],
    'attributes' => [
        'name' => 'el nombre',
        'email' => 'el correo electrónico',
        'password' => 'la contraseña',
        'current_password' => 'la contraseña actual',
        'role' => 'el rol',
        'is_active' => 'el estado',
    ],
];
