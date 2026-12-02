# Skills para ChecaTurno (PHP · Laravel · MySQL)

Copia la carpeta `.claude/skills/` a la raíz del repositorio de ChecaTurno y haz commit. Claude Code las carga solo: cada skill se activa cuando la tarea coincide con su descripción.

Descargado el 2 de diciembre de 2026. Todas son de licencia abierta (MIT, Apache 2.0 o MIT + CC-BY-SA 4.0); las licencias están en `.claude/skills/_licencias/` y dentro de cada skill de Anthropic.

## Paso 1 (el más importante): instala Laravel Boost cuando crees el proyecto

Laravel Boost es el paquete **oficial** de Laravel para agentes de IA. No lo copié aquí porque sus skills son plantillas que se generan según las versiones exactas que tengas instaladas (Laravel, Pest o PHPUnit, Livewire, Tailwind...). Además trae un servidor MCP con búsqueda en la documentación de tu versión, `tinker`, consultas a la base de datos y lectura de logs.

```bash
composer require laravel/boost --dev
php artisan boost:install   # elige Claude Code; genera CLAUDE.md, .mcp.json y skills en .claude/skills
```

Incluye `laravel-best-practices` (consultas, N+1, índices, migraciones, colas, seguridad, validación) y `testing-best-practices`.

## Paso 2: las skills de este paquete

### Laravel del día a día (de `jpcaparas/superpowers-laravel`, MIT, commit c5198b1)
Elegí 27 de 57. Les cambié el nombre de `laravel:xxx` a `laravel-xxx` para que funcionen como skills de proyecto. Sin más cambios.

| Skill | Por qué sirve en ChecaTurno |
|---|---|
| laravel-migrations-and-factories | Tablas de empleados, turnos, checadas, incidencias, con factories para pruebas |
| laravel-eloquent-relationships, laravel-performance-eager-loading, laravel-performance-select-columns | Reportes de horas sin consultas N+1 |
| laravel-transactions-and-consistency | Checadas atómicas: entrada/salida/descanso sin registros duplicados |
| laravel-data-chunking-large-datasets | Cálculo de prenómina sobre miles de checadas |
| laravel-task-scheduling, laravel-queues-and-horizon | Cierres diarios, detección de faltas y retardos, exportes en segundo plano |
| laravel-form-requests, laravel-policies-and-authorization | Validación y permisos por rol (empleado, supervisor, RR. HH.) |
| laravel-routes-best-practices, laravel-controller-cleanup, laravel-api-resources-and-pagination, laravel-rate-limiting | API para checador o app móvil |
| laravel-exception-handling-and-logging, laravel-config-env-storage | Operación y bitácora |
| laravel-internationalization-and-translation | Interfaz en español de México |
| laravel-tdd-with-pest, laravel-controller-tests, laravel-quality-checks | Pruebas con Pest, Pint, PHPStan/Larastan |
| laravel-writing-plans, laravel-executing-plans, laravel-code-review-requests, laravel-complexity-guardrails | Flujo de trabajo: planear, ejecutar por pasos y revisar |
| laravel-runner-selection, laravel-using-laravel-superpowers, laravel-php-attributes | Detectan Sail o PHP local y sirven de índice a las demás |

### MySQL
- **database-design** (Chris Graffagnino, MIT, commit fa07bd7): diseño de esquemas, tipos de datos, índices, EXPLAIN, transacciones y bloqueos, con una guía específica de MySQL 8 / InnoDB. Es un repo pequeño y reciente, pero el contenido es sólido. No encontré otra skill de MySQL que valiera la pena.

### PHP moderno y seguridad (Netresearch, MIT + CC-BY-SA 4.0)
- **php-modernization** (commit d0abb6c): PHP 8.1 a 8.5, enums, readonly, DTOs, PHPStan, Rector, PHP-CS-Fixer. Sus scripts de verificación necesitan `uv` o Python 3.11.
- **security-audit** (commit 9f5bf7c): OWASP Top 10, CWE Top 25, escáner de patrones PHP. Importante porque ChecaTurno maneja datos personales y laborales (LFPDPPP). Trae referencias de otros stacks (TYPO3, Go, AWS) que Claude solo lee si aplican.

### De Anthropic (`anthropics/skills`, Apache 2.0, commit 6e83444)
- **webapp-testing**: probar las pantallas de checada y reportes con Playwright.
- **skill-creator**: para crear skills propias de ChecaTurno, por ejemplo reglas de la LFT sobre jornada, horas extra dobles/triples y formato del layout de prenómina.

## Qué descarté y por qué
- **El plugin completo de superpowers-laravel**: trae un hook de inicio de sesión que ejecuta un script en cada arranque. Solo tomé las carpetas de skills, sin hooks.
- **Skills de superpowers-laravel fuera del alcance**: Nova, Filament, Horizon dashboards, búsqueda vectorial, AI SDK, upgrade a Laravel 13, patrones de prompting.
- **leeovery/claude-laravel, iSerter/laravel-claude-agents, laraclaude**: muy opinionados o se traslapan con Boost y superpowers.
- **laravel-api-skill (JustSteveKing, streeboga)**: imponen una arquitectura JSON:API completa; demasiado para empezar.
- **Colecciones gigantes (sickn33/agentic-awesome-skills, ComposioHQ/awesome-claude-skills)**: listas, no skills revisadas; nada específico de Laravel que superara lo elegido.
- **Skills de PHPUnit/Dusk de LambdaTest**: orientadas a su nube de pruebas.

## Seguridad
Revisé el contenido antes de empaquetarlo: no hay instrucciones ocultas ni llamadas de red. Los únicos scripts que tocan la red son de security-audit (`gh api` de solo lectura para revisar la configuración del repo). Las coincidencias de `eval()` o `api_key` son patrones de detección, no código que se ejecute.
