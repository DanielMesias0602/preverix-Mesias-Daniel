# Bitácora técnica — Día 6

**Proyecto:** PREVERIX — Inteligencia de Proveedores  
**Base local:** `preverix_db`, MySQL en `127.0.0.1:3307`  
**Producción:** `https://preverix-mesias.infinityfreeapp.com` (`if0_43657810_preverix_db` en InfinityFree)  
**Alcance:** Pruebas unitarias PHPUnit, batería de ataques e inyección, revisión de seguridad OWASP (`S1`–`S6`), gobernanza, despliegue en la nube y acta de aceptación v1.0.

## 1. Prompts principales de trabajo con el agente de código

1. **Estructura base del Día 6 y análisis de desacoplamiento:** Crear `tests/ataques/atq1.txt`–`atq5.txt` (`atq1.txt` y `atq2.txt` con ataques iniciales y `atq3.txt`–`atq5.txt` vacíos para redacción del equipo), las bases `tests/VerificadorTest.php`, `tests/AuditorTest.php`, `tests/PlanR01Test.php`, las plantillas en `docs/` (`seguridad.md`, `gobernanza.md`, `despliegue.md`, `acta-aceptacion.md`, `bitacora-dia6.md`) y verificar si las reglas de `app/verificador.php`, `app/auditor.php` y `app/plan_r01.php` están desacopladas de la base de datos.
2. **Suite de 15 pruebas unitarias PHPUnit:** Leer las firmas exactas de `app/verificador.php`, `app/auditor.php` y `app/plan_r01.php` e implementar 15 pruebas deterministas con datos fijos (8 de `VR-1` a `VR-8`, 4 del auditor y 3 del Plan R01) ejecutadas con `vendor/phpunit.phar` (`--testdox`), verificando además que `vendor/` permanezca ignorado por `.gitignore`.
3. **Revisión de seguridad `S1`–`S6` y acta de aceptación:** Inspeccionar el código real (`app/`, `mcp/servidor.py`, `.gitignore`, historial Git con `git log --all -S "gsk_"` y `"AIza"`), crear `database/usuario_app.sql` con permisos mínimos (`SELECT, INSERT, UPDATE`) para despliegue, completar `docs/seguridad.md` y enlazar evidencia verificable en `docs/acta-aceptacion.md`.
4. **Cierre de ataques e incorporación de reflexión individual:** Verificar el contenido completo de `tests/ataques/atq1.txt`–`atq5.txt`, actualizar `S5` y `RQ-03` de *Parcial* a *Cumple*, e insertar la reflexión individual redactada por el autor en `docs/acta-aceptacion.md`.
5. **Contraste de `docs/gobernanza.md` con IA:** Revisar si el documento `docs/gobernanza.md` (redactado sin IA) cumple con los 5 bloques (A–E), la extensión máxima, los controles reales del PMV y la regla de no inventar artículos ni reglamentos de las Leyes N.° 29733 y N.° 31814.
6. **Preparación para despliegue en InfinityFree y ajuste de `app/header.php`:** Auditar rutas e includes en `app/` para servir el sitio desde la raíz `htdocs/`, modificar `app/header.php` para mostrar dinámicamente `"Entorno local"` o `"Entorno en la nube"` según `$_SERVER['HTTP_HOST']` (escapado con `htmlspecialchars`), y registrar los resultados validados en `docs/despliegue.md` y `docs/bitacora-dia6.md`.

## 2. Régimen de uso de IA aplicado

- **Pruebas automatizadas (`tests/VerificadorTest.php`, `tests/AuditorTest.php`, `tests/PlanR01Test.php`):** generadas con el agente de código con nombres descriptivos por regla/caso y verificadas manualmente en terminal con `vendor/phpunit.phar`.
- **Ataques `ATQ-3`, `ATQ-4` y `ATQ-5` (`tests/ataques/`):** redactados directamente por el equipo sin IA.
- **Gobernanza (`docs/gobernanza.md`) y reflexión individual (`docs/acta-aceptacion.md`):** redactados sin IA por el equipo; la IA se utilizó únicamente para contrastar `docs/gobernanza.md` frente a los criterios de la rúbrica (consulta registrada en el punto 5 de la sección anterior).

## 3. Enmiendas técnicas

- **Pruebas unitarias (`vendor/phpunit.phar`):** se ejecutó `C:\xampp\php\php.exe vendor/phpunit.phar --testdox tests/VerificadorTest.php tests/AuditorTest.php tests/PlanR01Test.php` con resultado **OK (15 tests, 39 assertions)** en PHP 8.2.12 / PHPUnit 11.5.58. **Sin enmiendas pendientes en `app/`**.
- **`vendor/phpunit.phar` fuera de Git:** se verificó con `git status --short` que `vendor/` permanece ignorado por `.gitignore`.
- **Usuario de base de datos para despliegue (`S4`):** se creó `database/usuario_app.sql` con `CREATE USER` y `GRANT SELECT, INSERT, UPDATE` para `preverix_app` (distinto de `root`) y `GRANT SELECT` para `preverix_mcp`.
- **Detección automática de entorno en `app/header.php`:** se reemplazó el texto fijo `"Entorno local"` por la lectura de `$_SERVER['HTTP_HOST']` (muestra `"Entorno local"` si empieza con `localhost` o `127.0.0.1`, y `"Entorno en la nube"` en cualquier otro dominio, escapado con `htmlspecialchars`), manteniendo intacta la estructura HTML y clases CSS.
- **Resolución de rutas en `app/extractor_ai.php` y validación con Groq en producción:** en InfinityFree se ajustó la lectura de `.env` y `prompts/extractor_v1.md` en la raíz `htdocs/` (protegiendo `.env` con `.htaccess`) y se validó el funcionamiento de llamadas salientes cURL desde `extraer.php` hacia Groq (`groq:openai/gpt-oss-20b`).

## 4. Decisiones del día

- **Revisión de seguridad `S1`–`S6` (`docs/seguridad.md`):** todas las filas (`S1` a `S6`) quedaron en estado **Cumple**, incluyendo `S5` tras completar la batería `tests/ataques/atq1.txt`–`atq5.txt` y verificar su neutralización mediante `instrucciones_detectadas`, `VR-6` y el agente de solo lectura.
- **Despliegue público en InfinityFree (`docs/despliegue.md`):** se eligió la Opción 1 (`https://preverix-mesias.infinityfreeapp.com`, base `if0_43657810_preverix_db` con usuario `if0_43657810`), importando esquema y datos `DEMO` en 3 bloques para evitar el error `#1451` de claves foráneas y validando la carga en ventana de incógnito (`F4`).
- **Alcance de componentes locales (`mcp/servidor.py` y `n8n`):** se decidió mantener el servidor MCP y el flujo de `n8n` en entorno local debido al bloqueo anti-bots de InfinityFree sobre peticiones entrantes sin navegador, conforme a la sección 7 de la guía.
