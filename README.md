# PREVERIX — Reto de Producto Minimo Viable

**Universidad Nacional de Canete - Escuela Profesional de Ingenieria de Sistemas**
Curso: Inteligencia Artificial (VI Ciclo - 2026-II) | Docente: Dra. Amanda Duran Carhuamaca

## Equipo Mesias-Daniel

| Integrante | Rol |
|---|---|
| Daniel Mesias De la Cruz | Desarrollador principal |

## Que es PREVERIX?

PREVERIX es un sistema de inteligencia comercial B2B que ayuda a un proveedor de productos FRP/PRFV (rejillas, plataformas y tuberias de plastico reforzado con fibra de vidrio) a identificar con evidencia oficial los cargos, canales de homologacion y rutas de contacto de un cliente objetivo en el sector minero. Esta entrega organiza evidencias en MySQL y ofrece vistas PHP para la ficha, el directorio, el detalle de evidencia, su registro/correccion y la auditoria de vacios. La integracion del Extractor con la API de Gemini y la exportacion del plan de accion R01 forman parte del diseño del PMV, pero no estan implementadas en esta entrega.

## Estructura del repositorio y enlaces directos

### 📁 `database/`

- [`database/schema.sql`](database/schema.sql) — Esquema relacional MySQL InnoDB con invariantes en base de datos.
- [`database/seed.sql`](database/seed.sql) — Datos semilla del caso Minera Las Bambas.

### 📁 `app/` (aplicación PHP)

- [`app/index.php`](app/index.php) — P1. Ficha de expediente, matriz 3×3 y plan de acción R01.
- [`app/cargos.php`](app/cargos.php) — P2. Directorio de cargos y personas con filtros y etiquetas visuales.
- [`app/detalle.php`](app/detalle.php) — P3. Detalle con evidencia, título, idioma, traducción e historial de versiones.
- [`app/evidencia.php`](app/evidencia.php) — P4. Registrar o corregir afirmación y registrar fuentes.
- [`app/auditoria.php`](app/auditoria.php) — Panel de auditoría de invariantes y bitácora de rechazos.
- [`app/config.example.php`](app/config.example.php) — Plantilla de configuración PDO sin credenciales reales.

### 📁 `docs/`

- [`docs/D0.pdf`](docs/D0.pdf) — Documento base del reto (Día 1).
- [`docs/adr/ADR-001-motor-bd.md`](docs/adr/ADR-001-motor-bd.md) — Decisión arquitectónica: motor de base de datos.
- [`docs/adr/ADR-002-proveedor-ia.md`](docs/adr/ADR-002-proveedor-ia.md) — Decisión arquitectónica: proveedor de IA.
- [`docs/validacion.md`](docs/validacion.md) — Registro de validación y pruebas de aceptación (Día 2).
- [`docs/bitacora-dia3.md`](docs/bitacora-dia3.md) — Bitácora técnica del Día 3, invariantes y enmiendas.

### 📁 `.kiro/`

- Steering: [`.kiro/steering/product.md`](.kiro/steering/product.md), [`.kiro/steering/tech.md`](.kiro/steering/tech.md), [`.kiro/steering/structure.md`](.kiro/steering/structure.md) y [`.kiro/steering/reglas-preverix.md`](.kiro/steering/reglas-preverix.md).
- Especificación PMV: [`.kiro/specs/preverix-pmv/requirements.md`](.kiro/specs/preverix-pmv/requirements.md), [`.kiro/specs/preverix-pmv/design.md`](.kiro/specs/preverix-pmv/design.md) y [`.kiro/specs/preverix-pmv/tasks.md`](.kiro/specs/preverix-pmv/tasks.md).

## Cómo abrir la aplicación

1. Inicia **Apache** y **MySQL** (puerto `3307`) en XAMPP Control Panel.
2. En `http://localhost/phpmyadmin`, importa sobre una base limpia `database/schema.sql` y luego `database/seed.sql`.
3. Copia [`app/config.example.php`](app/config.example.php) como `app/config.php`. Este archivo local está excluido del repositorio en `.gitignore`.
4. Abre `http://localhost/preverix-MesiasDaniel/app/index.php`.

## Cinco pruebas en vivo (Validación V1 – V5)

| Prueba | Qué se hace | Resultado esperado |
|---|---|---|
| **V1** | Intentar guardar una afirmación sin fuente: primero desde P4 (`app/evidencia.php`) y luego con un `INSERT` directo en phpMyAdmin. | El formulario lo impide y la base devuelve error. El directorio no cambia. |
| **V2** | Abrir en P3 (`app/detalle.php`) un cargo cuyo título original está en inglés. | Se ven el título original y la traducción en campos distintos. |
| **V3** | Filtrar en P2 (`app/cargos.php`) hasta mostrar un cargo sin titular y una persona sin cargo. | Ambos registros existen y se muestran sin error. |
| **V4** | Corregir desde P4 (`app/evidencia.php`) el valor de una afirmación. | Aparece la versión 2 como vigente y la versión 1 como histórica en P3 (`app/detalle.php`). |
| **V5** | Mostrar en P2 (`app/cargos.php`) una afirmación «Confirmado por fuente oficial» junto a otra «Sugerido por PREVERIX». | Se distinguen a simple vista; los registros simulados llevan su etiqueta `Simulado`. |