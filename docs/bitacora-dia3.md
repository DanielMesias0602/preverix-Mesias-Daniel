# Bitacora tecnica — Dia 3

**Proyecto:** PREVERIX
**Equipo:** Mesias-Daniel
**Herramienta registrada:** Agente de programacion en VS Code + Gemini

## A. Prompts

No se documentan en este bloque prompts de ejecucion de las pruebas V1-V5. Esas pruebas se ejecutan en vivo por el equipo.

### Prompt 1 — Estructura base del Día 3

> Lee `.kiro/steering/structure.md` y `.gitignore`. Crea únicamente la estructura base de carpetas y archivos exigida para el Día 3 dentro de este repositorio, sin modificar ningún archivo del Día 2:
>
> - `database/schema.sql` (archivo vacío)
> - `database/seed.sql` (archivo vacío)
> - `app/config.example.php` (plantilla PHP que retorne un array de configuración para MySQL local en XAMPP: host `127.0.0.1`, port `3307`, dbname `preverix_db`, user `root`, password vacío y charset `utf8mb4`, sin credenciales reales)
> - `docs/bitacora-dia3.md` (archivo vacío)
>
> Además, revisa `.gitignore` en la raíz y agrega la línea `app/config.php` para asegurar que las credenciales locales nunca se suban al repositorio. No generes todavía el código SQL ni las pantallas PHP.

### Prompt 2 — Esquema de base de datos (`database/schema.sql`)

> Lee `.kiro/specs/preverix-pmv/design.md`, `.kiro/specs/preverix-pmv/requirements.md`, `.kiro/steering/reglas-preverix.md` y `.kiro/steering/structure.md`. Genera `database/schema.sql` para MySQL sobre XAMPP con motor InnoDB, charset `utf8mb4`, todas las claves foráneas con `ON DELETE RESTRICT` y convenciones snake_case en español. Respeta las 9 entidades principales del diseño (`organizacion`, `cargo`, `persona`, `vinculo`, `fuente`, `afirmacion`, `expediente`, `celda_matriz`, `accion`) más `bitacora_rechazo`.
>
> Haz cumplir las restricciones SQL reales de INV-1 a INV-8:
>
> - INV-1: En `afirmacion`, `fuente_id` es `INT NOT NULL` con `FOREIGN KEY` hacia `fuente(id)` y `ON DELETE RESTRICT`.
> - INV-2: En `cargo`, existen `titulo_original VARCHAR(500) NOT NULL`, `idioma_titulo VARCHAR(20) NOT NULL` y `titulo_traduccion VARCHAR(500) NULL`.
> - INV-3: `cargo`, `persona` y `vinculo` son tablas distintas. En `vinculo`, `cargo_id` es `INT NULL` con `FOREIGN KEY` hacia `cargo(id)` y `ON DELETE RESTRICT`. `persona` no tendrá ningún campo de cargo.
> - INV-4: En `fuente`, `fecha_consulta DATETIME NOT NULL` y `fecha_del_dato DATE NULL`.
> - INV-5: En `cargo` y `afirmacion`, `estado_evidencia` y `estado_vigencia` deben ser campos `ENUM`. `estado_evidencia` acepta exactamente `Confirmado por el cliente`, `Declarado por el profesional`, `Corroborado por fuentes independientes`, `Reportado por tercero`, `Sugerido por PREVERIX`, `Pendiente o en conflicto` y `Validado por el usuario`. `estado_vigencia` acepta exactamente `vigente con evidencia`, `vigencia pendiente` e `histórico`.
> - INV-6: En `afirmacion`, usa `version INT NOT NULL DEFAULT 1`, `es_historico TINYINT(1) NOT NULL DEFAULT 0` y `afirmacion_anterior_id INT NULL` con `FOREIGN KEY` hacia `afirmacion(id)` y `ON DELETE RESTRICT`.
> - INV-8: Todo registro simulado lleva un código que empieza por `DEMO-` mediante `CHECK`:
>   - `persona`: `CHECK (es_simulada = 0 OR identificador LIKE 'DEMO-%')`
>   - `cargo`: `CHECK (es_simulado = 0 OR codigo LIKE 'DEMO-%')`
>   - `fuente`: `CHECK (origen <> 'simulada' OR codigo LIKE 'DEMO-%')`
>
> No existen columnas de correo ni de teléfono en ninguna tabla.
>
> Aplica también estas enmiendas mínimas:
>
> - En `expediente`, agrega `pais VARCHAR(100) NOT NULL` y `oferta TEXT NOT NULL`.
> - En `cargo`, agrega `codigo VARCHAR(50) NULL` y `es_simulado TINYINT(1) NOT NULL DEFAULT 0`.
> - En `fuente`, agrega `codigo VARCHAR(50) NULL` y admite el origen `simulada`.
> - En `afirmacion`, agrega `estado_vigencia ENUM(...) NOT NULL`, `cargo_id INT NULL` con `FOREIGN KEY` hacia `cargo(id)` y `persona_id INT NULL` con `FOREIGN KEY` hacia `persona(id)`; ambas relaciones usan `ON DELETE RESTRICT`.

### Prompt 3 — Datos semilla (`database/seed.sql`)

> Carga el caso Minera Las Bambas con 1 organizacion real, 6 fuentes (3 reales con `fecha_del_dato = NULL` y 3 con codigo `DEMO-`), 10 cargos, 8 personas con identificadores `DEMO-`, 8 vinculos (6 con cargo y 2 con `cargo_id = NULL`), 25 afirmaciones, 9 celdas de matriz, 1 expediente y 6 hitos R01 en estado `'pendiente'`.

### Prompt 4 — Aplicacion web PMV (`app/`)

> Implementa el PMV en PHP 8 sin frameworks, usando PDO preparado, `htmlspecialchars`, proteccion CSRF y registro de rechazos en `bitacora_rechazo`. Crea las vistas P1 (`app/index.php`), P2 (`app/cargos.php`), P3 (`app/detalle.php`), P4 (`app/evidencia.php`) y Auditoria (`app/auditoria.php`).

### Prompt 5 — Auditoria de consistencia, privacidad y seguridad pre-GitHub

> Revisa de forma cruzada `database/schema.sql`, `database/seed.sql` y `app/`; valida la sintaxis con `php -l`; confirma que `app/config.php` esta protegido por `.gitignore` y verifica el cumplimiento de la Ley N.° 29733.

### Prompt 6 — Actualizacion de portada (`README.md`)

> Organiza `README.md` con enlaces por carpetas (`database/`, `app/`, `docs/`, `.kiro/`) y documenta los pasos de instalacion en XAMPP. Anade una tabla de referencia con las 5 pruebas en vivo V1-V5 que ejecutara el equipo.

## B. Tres explicaciones

### 1. Restricciones de `afirmacion` y prefijo DEMO en `database/schema.sql`

Fragmento real:

```sql
CONSTRAINT fk_afirmacion_fuente
    FOREIGN KEY (fuente_id) REFERENCES fuente (id)
    ON DELETE RESTRICT,
CONSTRAINT fk_afirmacion_anterior
    FOREIGN KEY (afirmacion_anterior_id) REFERENCES afirmacion (id)
    ON DELETE RESTRICT
```

Tambien se define `fuente_id INT NOT NULL`, junto con `version`, `es_historico` y `afirmacion_anterior_id`. En los controles DEMO, `persona`, `cargo` y `fuente` usan `CHECK` para exigir identificadores que comiencen por `DEMO-`.

**Explicacion:** La base impide que una afirmacion quede sin fuente, impide borrar una fuente o version anterior referenciada y conserva el encadenamiento de correcciones. Los `CHECK` impiden que un dato marcado como simulado pierda su identificador demostrativo. Esto hace cumplir INV-1, INV-6 e INV-8.

### 2. Funcion transaccional `createNewAffirmationVersion()` en `app/db.php`

Fragmento real:

```php
$pdo->beginTransaction();

$lockStatement = $pdo->prepare(
    'SELECT version, es_historico FROM afirmacion WHERE id = :id FOR UPDATE'
);
$lockStatement->execute(['id' => $previousId]);

$updateStatement = $pdo->prepare(
    'UPDATE afirmacion SET es_historico = 1 WHERE id = :id',
);
$updateStatement->execute(['id' => $previousId]);

$newId = insertAffirmation(
    $pdo,
    $normalized,
    (int) $previous['version'] + 1,
    0,
    $previousId,
);

$pdo->commit();
```

**Explicacion:** Esta funcion bloquea la version anterior, marca como historica la fila vigente y crea una nueva fila con la version siguiente enlazada por `afirmacion_anterior_id`. Si falla una operacion o se detecta una condicion concurrente, revierte la transaccion. Hace cumplir INV-6 y evita borrar o sobrescribir la evidencia anterior.

### 3. Validacion `validateDemoInput()` y registro en `bitacora_rechazo`

Fragmento real:

```php
function validateDemoInput(PDO $pdo, string $table, string $identifier, array $payload): void
{
    try {
        validateDemoIdentifier($identifier);
        assertNoContactPatterns($payload);
    } catch (InvalidArgumentException $exception) {
        logRejectedAttempt($pdo, $table, $payload, $exception->getMessage());
        throw new ValidationException($exception->getMessage());
    }
}
```

**Explicacion:** El identificador debe comenzar por `DEMO-`, no puede contener patrones de correo o telefono y todo el payload se revisa antes de aceptar el dato. Si falla, se guarda solo el conjunto de campos recibidos y el motivo en `bitacora_rechazo`; no se guardan valores personales ni se realiza la escritura rechazada. Hace cumplir INV-8 y las medidas de privacidad de la Ley N.° 29733.

## C. Tareas

El listado [`tasks.md`](../.kiro/specs/preverix-pmv/tasks.md) describe mas trabajo que el implementado al cierre del Dia 3. El estado siguiente se deduce de los archivos presentes y su contenido real.

| Estado | Tareas verificadas |
|---|---|
| Hechas hoy — Dia 3 | Esquema MySQL en [`database/schema.sql`](../database/schema.sql); datos semilla en [`database/seed.sql`](../database/seed.sql); P1 `app/index.php`, P2 `app/cargos.php`, P3 `app/detalle.php` y P4 `app/evidencia.php`; panel [`app/auditoria.php`](../app/auditoria.php); bitacora de rechazos y [`README.md`](../README.md). |
| Pendientes — dias posteriores | Integracion real del Extractor de IA con Gemini descrita en T-13/INV-7; servidor MCP descrito en T-22; flujo n8n descrito en T-23; plan R01 y exportacion descritos en T-21/T-16; scripts SQL/PHP de las pruebas RQ automatizadas descritas en T-24 a T-31. |
| Descartadas o limpiadas | No hay scripts temporales de prueba dentro del repositorio final. Las carpetas de pruebas propuestas en `tasks.md` no se dejaron como archivos SQL/PHP temporales. Esta limpieza evita entregar artefactos que no forman parte del PMV ni confundirlos con las pruebas V1-V5, que ejecutara el equipo en vivo. |

## D. Enmiendas al diseño

Comparacion entre [`design.md`](../.kiro/specs/preverix-pmv/design.md), [`database/schema.sql`](../database/schema.sql) y [`app/`](../app/).

| Cambio / Elemento | Que decia `design.md` | Que dice ahora | Por que se realizo el cambio |
|---|---|---|---|
| `expediente.pais` | El expediente mostraba organizacion y otros datos, pero no tenia `pais` obligatorio en su diccionario. | `expediente.pais VARCHAR(100) NOT NULL` esta en el esquema y el seed carga `'Peru'`. | Completar la ficha inicial con los 4 campos obligatorios: cliente, pais, oferta y objetivo. |
| `expediente.oferta` | Indicaba `oferta_proveedor` en el ejemplo de plan R01, pero el diccionario no incluia un campo obligatorio propio en expediente. | `expediente.oferta TEXT NOT NULL` esta en el esquema y contiene la oferta FRP/PRFV del seed. | Persistir la oferta real del proveedor junto con el expediente y validar la ficha. |
| `cargo.codigo` / `es_simulado` | El modelo de cargo no tenia un codigo identificador ni una marca explicita de registro simulado. | `cargo.codigo VARCHAR(50) NULL` y `cargo.es_simulado TINYINT(1) NOT NULL DEFAULT 0`; los 10 cargos usan codigos `DEMO-CRG-*`. | Identificar y separar cargos sinteticos mediante CHECK/INV-8. |
| `fuente.codigo` / origen `simulada` | El diccionario describia `origen` como oficial, tercero o republicacion y no tenia codigo de fuente. | `fuente.codigo VARCHAR(50) NULL`; el origen admite `simulada` y las tres fuentes DEMO usan `DEMO-FNT-*`. | Vincular los datos simulados a un identificador verificable y distinguirlos de fuentes reales. |
| `afirmacion.cargo_id` / `persona_id` | `afirmacion` solo describia el enlace directo a `fuente` y version anterior; no tenia referencias opcionales a cargo/persona en el diccionario. | Ambas columnas son `INT NULL` con FK a `cargo(id)` y `persona(id)` y `ON DELETE RESTRICT`. | Permitir que P3 muestre afirmaciones asociadas directamente a cargos/personas y conservar relaciones sin obligar ambas. |
| P1 — Ficha de expediente | Proponia seis pantallas, incluida una ficha con organizacion, oferta, modo, profundidad, formato y ruta activa. | [`app/index.php`](../app/index.php) funciona como P1 y carga el expediente de Minera Las Bambas con R00. | Mantiene el flujo inicial del PMV y muestra el expediente que existe en el seed. |
| P2 — Directorio | La designacion original ubicaba Registro de Fuentes e Ingesta como pantalla 2. | [`app/cargos.php`](../app/cargos.php) implementa P2 como directorio de cargos y personas. | Organiza P1-P4 segun la implementacion entregada: ficha, directorio, detalle y registro/correccion. |
| P3 — Evidencias/detalle | Disenaba una Base de Evidencias y Versionado independiente. | [`app/detalle.php`](../app/detalle.php) implementa P3 con detalle, evidencia, versiones actuales e historicas. | Une la consulta de cargos/personas con sus afirmaciones y el historial, sin crear una pantalla separada no requerida. |
| P4 — Registro/correccion | Disenaba la pantalla 2 como registro de fuentes e ingesta/Extractor y separaba evidencias en pantalla 3. | [`app/evidencia.php`](../app/evidencia.php) implementa P4 para registrar, corregir y versionar afirmaciones. | Entrega el flujo P4 sobre el esquema real, sin afirmar una integracion Gemini que todavia no existe en el repositorio. |
| Pantalla 5 — Auditoria | El `design.md` reservaba Auditoria de vacios como pantalla 5 y Estratega como pantalla 6. | [`app/auditoria.php`](../app/auditoria.php) representa el panel de auditoria y [`app/db.php`](../app/db.php) conserva la logica de rechazo y versionado. | Se implementa la auditoria PMV disponible hoy; el plan R01 de Gemini/n8n no se presenta como ya integrado. |

## E. Fuentes oficiales

Las siguientes fuentes son las tres filas reales que aparecen en [`database/seed.sql`](../database/seed.sql). Las demas fuentes del seed son datos DEMO.

| Identificador / Titulo | Enlace (URL) | Fecha de consulta (`fecha_consulta`) | Que dato exacto se tomo |
|---|---|---|---|
| Fuente 1 — Pagina corporativa de operaciones de Las Bambas (MMG) | https://www.mmg.com/operations/las-bambas/ | `2026-12-06 12:20:00`; `fecha_del_dato = NULL` (INV-4: vigencia pendiente) | Composicion del consorcio (MMG 62,5 %, Guoxin 22,5 % y CITIC 15 %), MMG como operador, ubicacion cerca de Challhuahuacho entre Cotabambas y Grau (Apurimac), capacidad de 450.000 toneladas de cobre al ano, produccion 2025 de 410.834 toneladas y oficina corporativa en Av. El Derby 055, Torre 3, Oficina 902, Surco, Lima. |
| Fuente 2 — Registro de proveedores de Minera Las Bambas | https://www.lasbambas.com/accesos-directos-suppliers-supplier-registration | `2026-12-06 12:20:00`; `fecha_del_dato = NULL` (INV-4: vigencia pendiente) | Registro de proveedores en tres pasos: Datos de la empresa, Datos de contacto comercial e Informacion adicional; homologacion con auditorias en campo para evaluar y retroalimentar el desempeno de proveedores. |
| Fuente 3 — Sustainability Report 2024 de Las Bambas (MMG) | https://www.mmg.com/content/uploads/2025/10/LAS-BAMBAS-SUSTAINABILITY-REPORT-2024.pdf | `2026-12-06 12:20:00`; `fecha_del_dato = NULL` (INV-4: vigencia pendiente) | Procesamiento de roca triturada hasta 0,18 milimetros en planta concentradora y exigencia de cumplimiento del Supplier Code of Conduct y debida diligencia de proveedores en el capitulo `Responsible supply chain`. |

## Puesta en marcha desde cero con XAMPP

1. Instala XAMPP y inicia **Apache** y **MySQL**. Comprueba que MySQL usa el puerto `3307`.
2. Ubica el repositorio completo en `C:\xampp\htdocs\preverix-MesiasDaniel`.
3. En `http://localhost/phpmyadmin`, importa [`database/schema.sql`](../database/schema.sql) y luego [`database/seed.sql`](../database/seed.sql).
4. Desde PowerShell, copia la plantilla local:

   ```powershell
   Set-Location 'C:\xampp\htdocs\preverix-MesiasDaniel'
   if (-not (Test-Path '.\app\config.php')) {
       Copy-Item '.\app\config.example.php' '.\app\config.php'
   }
   ```

5. Revisa `app/config.php` si existe en tu equipo. Usa [`app/config.example.php`](../app/config.example.php) como plantilla. Esta ruta esta excluida por [`.gitignore`](../.gitignore).
6. Abre `http://localhost/preverix-MesiasDaniel/app/index.php`.
