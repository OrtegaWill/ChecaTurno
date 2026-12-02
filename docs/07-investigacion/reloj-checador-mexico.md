# Investigación: cómo debe funcionar un reloj checador web en México

**Estado:** Propuesto · Apoya la Fase 5. **Aviso:** las referencias legales son un punto de partida; no son asesoría legal y deben confirmarse con un abogado laboral o contador antes de operar. Fuentes por consultar: [STPS, preguntas frecuentes sobre la reducción a 40 horas](https://www.gob.mx/stps/documentos/reduccion-de-la-jornada-laboral-a-40-horas-preguntas-frecuentes?state=published), [La Jornada, publicación en el DOF](https://www.jornada.com.mx/noticia/2026/05/01/politica/publican-en-dof-reforma-para-jornada-laboral-de-40-horas) y el texto vigente de la LFT y de la LFPDPPP en el sitio de la Cámara de Diputados / DOF. En esta sesión solo se obtuvieron los títulos de los resultados de búsqueda, no su contenido completo; lo que sigue combina esas referencias con el conocimiento general del tema y debe verificarse.

## 1. Qué hace un reloj checador (práctica común)

1. **Identifica** a la persona (tarjeta, huella, rostro, PIN, número + NIP).
2. **Registra** la hora con una fuente confiable y no editable por el empleado.
3. **Confirma** al instante con retroalimentación visible.
4. **Conserva** el registro de forma íntegra y lo hace consultable para reportes.
5. **Controla el equipo** que registra (hardware propio o, en la versión web, autorización de la computadora).

Un reloj web gana en costo y flexibilidad frente al hardware, pero pierde la garantía física del dispositivo; por eso ChecaTurno compensa con credencial de equipo revocable (SPEC-04), hora del servidor y auditoría.

## 2. Decisiones de funcionamiento propuestas para Fase 5

| Tema | Práctica | Propuesta para ChecaTurno |
|---|---|---|
| Identificación | PIN suele ser débil si es corto y público | Número de empleado + NIP de 6 dígitos con hash, bloqueo por intentos y límites por equipo (SPEC-03/05) |
| Hora | La hora del cliente es manipulable | Hora del servidor, mostrada con reloj resincronizado; nunca aceptada del navegador |
| Confirmación | Debe verse y entenderse en 1 s | Verde con nombre de pila, evento y hora; 5 s y se limpia; errores en rojo y sin ambigüedad |
| Privacidad en pantalla | Otros empleados pueden mirar | Solo primer nombre; NIP enmascarado; sin historial en pantalla; limpieza por inactividad |
| Evento | Algunos relojes alternan automáticamente | Dos botones explícitos (mockup vigente) con validación de secuencia en servidor |
| Doble toque | Genera duplicados | `request_id` idempotente, intervalo mínimo, transacción con bloqueo |
| Olvido de checar | Muy común | Incidencia automática + corrección con motivo y aprobación; nunca editar el original |
| Sin internet | Los relojes web no funcionan | Contingencia en papel y captura manual auditada; sin modo offline para no romper la hora confiable |
| Robo de credencial | Un equipo "autorizado" puede copiarse | Revocación inmediata, reautorización con token nuevo, IP opcional, auditoría por equipo |
| Compañeros que checan por otro (*buddy punching*) | Principal fraude en relojes de PIN | Mitigación organizativa: NIP secreto, bloqueo, revisión del supervisor, cámara del local; **no** se adopta biometría (datos sensibles, costo y riesgo LFPDPPP). Opciones futuras: foto opcional con aviso y consentimiento |
| Accesibilidad | Pantallas pequeñas y distancia | Letra grande, contraste AA, teclado numérico en pantalla para equipos táctiles |

## 3. Referencias legales mexicanas (punto de partida)

### Ley Federal del Trabajo (LFT)

- **Control de asistencia y conservación.** La LFT obliga al patrón a conservar documentos laborales, entre ellos controles de asistencia, y a presentarlos ante autoridad (art. 804). El plazo exacto de conservación debe confirmarse; ChecaTurno propone **no purgar** en v1 (D-8).
- **Jornada.** Máximos de 8 h diurna, 7 h nocturna y 7.5 h mixta (arts. 60 y 61). La jornada semanal máxima está en **reducción gradual a 40 horas** por la reforma publicada en el DOF en 2026 (calendario escalonado hacia 2030); confirmar la cifra vigente por año en la fuente oficial. ChecaTurno solo muestra una **advertencia informativa** al capturar un horario que exceda el máximo vigente (RN-HOR-01).
- **Horas extra.** Bella Qeen indicó que no aplican; el sistema no las calcula. Si un empleado trabajara más de lo programado, el reporte lo muestra como diferencia informativa; el tratamiento legal (dobles/triples, art. 66–68) es responsabilidad de la nómina.
- **Descanso semanal y prima dominical** (arts. 69 y 71) y **días de descanso obligatorio** (art. 74): por eso el sistema marca días de descanso y festivos trabajados para revisión (D-7).
- **Vacaciones** (art. 76, reforma 2023) y **prima vacacional del 25 %** (art. 80): el administrador captura saldos; el sistema no los calcula en v1.
- **Retardos:** la LFT no fija una tolerancia universal; se define en el reglamento interior de trabajo o en la práctica de la empresa. La propuesta (10 min) debe quedar por escrito en el reglamento o política interna.

### Protección de datos (LFPDPPP)

La ley de protección de datos personales en posesión de particulares fue reemplazada por una versión nueva publicada en 2025; la autoridad pasó a la Secretaría Anticorrupción y Buen Gobierno. Principios aplicables a ChecaTurno (confirmar con la versión vigente):

- **Aviso de privacidad** a los empleados antes de recabar datos (qué datos, para qué, con quién, cómo ejercer derechos ARCO).
- **Minimización:** solo nombre, número de empleado, horarios, checadas y contacto.
- **Sin biometría ni datos sensibles** en la v1.
- **Medidas de seguridad:** hash de NIP y contraseñas, HTTPS, control de acceso por rol, auditoría, respaldos.
- **Derechos ARCO:** procedimiento para que un empleado consulte o corrija sus datos (el portal y el administrador cubren consulta; la corrección de checadas sigue el proceso auditado).
- **Transferencias:** la prenómina exportada solo la ve quien tiene permiso; toda exportación queda en auditoría.

## 4. Qué debe hacer la empresa fuera del software

1. Publicar el aviso de privacidad y entregar a cada empleado su NIP en privado.
2. Incluir en el reglamento interior o política de asistencia: tolerancia, retardos, justificación de faltas, uso del checador y prohibición de checar por otro.
3. Definir el procedimiento de contingencia y quién captura checadas manuales.
4. Conservar respaldos y revisar la lista de equipos autorizados cada mes.

## 5. Reducción de la jornada a 40 horas (impacto en ChecaTurno)

El sistema no depende de una cifra: la jornada vive en los horarios que captura el administrador. Impacto: (a) la advertencia informativa de RN-HOR-01 usa un parámetro por año que el administrador actualiza; (b) los reportes muestran horas programadas por horario, de modo que un cambio de jornada es crear un horario nuevo y asignarlo con fecha; (c) se debe confirmar con asesoría el calendario aplicable a Bella Qeen.

## 6. Hallazgos que cambiaron el diseño

- La combinación **hora del servidor + credencial de equipo** es suficiente y proporcional para 10 empleados; no se justifica biometría.
- Mantener **checadas inmutables** con correcciones auditables es la mejor protección ante una revisión.
- Conviene mostrar el **retardo en el momento** de checar (transparencia), sin abrir disputa en el kiosco.
