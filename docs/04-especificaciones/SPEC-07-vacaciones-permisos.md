# SPEC-07 · Vacaciones y permisos

**Estado:** Propuesto · **Fase:** 6 · **Depende de:** SPEC-01, SPEC-03, SPEC-06

## 1. Vacaciones

### 1.1 Saldos (los captura el administrador)

- **RF-VAC-01** El administrador captura el saldo de días disponibles por empleado y año (`vacation_balances`) y puede ajustarlo con un movimiento `ADMIN_CREDIT` o `ADMIN_DEBIT` con descripción obligatoria.
- **RF-VAC-02** Toda variación del saldo genera una fila en `vacation_balance_movements` (nunca se edita el saldo "a mano" sin movimiento); el saldo es consistente con la suma de sus movimientos, y una prueba lo verifica.
- **RF-VAC-03** El empleado consulta su saldo y el historial de movimientos.
- **Apoyo legal (a confirmar, no se automatiza):** desde la reforma de 2023 (art. 76 LFT), el mínimo es de 12 días laborables al cumplir el primer año, +2 por cada año hasta 20 al quinto, y +2 cada cinco años después; la prima vacacional es de al menos 25 %. El administrador debe capturar saldos conformes a la ley o a lo pactado.

### 1.2 Solicitud

1. El empleado elige fechas de inicio y fin y un comentario opcional.
2. El sistema **calcula los días solicitados**: días laborales de su horario entre las fechas, sin festivos (`requested_days`). No se captura a mano.
3. Se valida: fechas futuras (o hoy), sin traslape con otra solicitud pendiente o aprobada, saldo suficiente en el año.
4. Queda `PENDING` y se notifica al supervisor (bandeja en pantalla; correo opcional si hay SMTP).

### 1.3 Autorización

- **RF-VAC-04** Supervisor (su equipo) o administrador aprueba o rechaza; comentario obligatorio al rechazar. Las solicitudes de un supervisor las resuelve el administrador (RN-ROL-02).
- **RF-VAC-05** Al **aprobar**, en una transacción con bloqueo del saldo: se verifica el saldo, se crea el movimiento `VACATION_USE` (negativo) vinculado a la solicitud y se actualiza el saldo. Un solo movimiento por solicitud (restricción única).
- **RF-VAC-06** Cancelar: el empleado cancela una solicitud `PENDING`. Cancelar una `APPROVED` futura la puede hacer el supervisor o administrador y genera un `REVERSAL` que devuelve los días.
- **RF-VAC-07** Los días aprobados no generan faltas ni retardos (RN-ASI-11) y las faltas ya generadas en esas fechas pasan a `JUSTIFIED` (RF-ASI-03).
- **RF-VAC-08** Calendario de vacaciones: el supervisor y el administrador ven quién está ausente por día.
- **RN-VAC-01** Las solicitudes en curso o pasadas no se editan; se cancelan y se crea otra.
- **RN-VAC-02** Si el saldo es insuficiente al aprobar, se rechaza la aprobación con mensaje; no se permite saldo negativo (`CHECK`).

## 2. Permisos

Ausencias o salidas por horas o días que no se descuentan de vacaciones: personal, médico, sin goce de sueldo, otro.

- **RF-PER-01** El empleado solicita con tipo, inicio y fin (fecha y hora) y motivo obligatorio.
- **RF-PER-02** El rango no puede ser inverso ni traslapar con otro permiso o vacación aprobados.
- **RF-PER-03** Autoriza supervisor o administrador con la misma regla de segregación; comentario obligatorio al rechazar.
- **RF-PER-04** Un permiso aprobado justifica retardos, salidas anticipadas y faltas dentro de su rango (RN-ASI-12) y se muestra en reportes con su tipo.
- **RF-PER-05** El tipo `UNPAID` (sin goce) se destaca en la prenómina; ChecaTurno no calcula el descuento.
- **RN-PER-01** Los permisos por incapacidad IMSS no son un tipo propio en la v1 (se justifican como incidencia; ver SPEC-06 §5).

## 3. Historial

Todas las solicitudes conservan estado, solicitante, revisor, fechas y comentarios; nada se borra; cada transición queda en auditoría.

## 4. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-VAC-01 | Dado un saldo de 5 días, cuando el empleado solicita 3 días laborales, entonces `requested_days = 3` calculado por el sistema, y queda `PENDING`. |
| CA-VAC-02 | Solicitud que abarca un festivo y un fin de semana no laboral → esos días no se cuentan. |
| CA-VAC-03 | Dado un saldo de 2 días, cuando se aprueba una solicitud de 3, entonces se rechaza y el saldo no cambia. |
| CA-VAC-04 | Cuando el supervisor aprueba, entonces existe exactamente un movimiento `VACATION_USE` y el saldo baja lo solicitado; aprobar dos veces seguidas (doble clic) no descuenta dos veces. |
| CA-VAC-05 | El supervisor intenta aprobar su propia solicitud → se rechaza. |
| CA-VAC-06 | Cancelar una vacación aprobada futura → `REVERSAL` y saldo restituido. |
| CA-VAC-07 | Solicitud con traslape con otra aprobada → se rechaza al crear. |
| CA-PER-01 | Permiso aprobado 10:00–12:00 → retardo de 10:30 nace `JUSTIFIED`. |
| CA-PER-02 | Un empleado ve solo sus solicitudes; un supervisor, las de su equipo. |
