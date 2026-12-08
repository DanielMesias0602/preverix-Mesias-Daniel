## Enmienda Día 4

### Contexto

El Día 4 incorpora extracción estructurada desde fuentes documentales y
verificación determinista en PHP, preservando la compatibilidad con las filas
semilla y relaciones del Día 3.

### Cambios del modelo

- Se mantiene `preverix_db` como base de datos del expediente. Las actualizaciones
  al esquema no requieren eliminar ni recrear los datos semilla del Día 3.
- `fuente` incorpora `fecha_dato DATE NULL`, conserva
  `fecha_del_dato DATE NULL` por compatibilidad, impone unicidad en `codigo` y
  valida `origen` (`oficial_cliente`, `declaracion_profesional`, `tercero`,
  `simulada`, `oficial_empresa` o `reporte_corporativo`).
- `persona` incorpora `titulo_original`, `idioma_titulo` y `traduccion_es`,
  todos nullable, para conservar títulos profesionales y traducciones por
  separado sin crear un cargo desde un perfil.
- `afirmacion` agrega los estados `Confirmado por el cliente` y
  `Declarado por el profesional`, además de `vigencia ENUM('pendiente',
  'vigente', 'historica')`. Mantiene `estado_vigencia`, versionado y las
  relaciones opcionales a `cargo` y `persona`.
- `descarte_extraccion` conserva sujeto, atributo, valor, literal, regla VR,
  motivo y fecha, con referencia obligatoria a `fuente`.
- Se mantienen los `CHECK` que exigen el prefijo `DEMO-` para identificadores
  simulados en `cargo`, `persona` y `fuente`, así como las FK con
  `ON DELETE RESTRICT`.

### Decisión de acceso MCP

El servidor usa exclusivamente `MCP_DB_USER` y `MCP_DB_PASS` para autenticarse
como `preverix_mcp`. En MySQL, las cuentas
`'preverix_mcp'@'127.0.0.1'` y `'preverix_mcp'@'localhost'` reciben únicamente
`SELECT` sobre `preverix_db.*`; no se almacenan contraseñas en el esquema ni en
la documentación. Todas las herramientas MCP son de consulta; `ejecutar_sql`
valida que la sentencia sea un único `SELECT` y rechaza localmente DML, DDL,
bloqueos y exportaciones antes de abrir la conexión.

El agente Ruta B dispone de `buscar_cargos`, `ver_afirmaciones`, `ver_vacios` y
`ver_expediente`. La herramienta de vacíos aplica en Python los mismos estados,
motivos, tareas D0 y cierre definidos por el auditor PHP. La ficha de expediente
incluye las seis acciones R01 y el estado que tienen en la base.

## Enmienda Día 5

### Auditoría determinista de vacíos

`app/auditor.php` contiene el clasificador PHP reutilizado por la página
`app/auditor.php`, el endpoint `app/api/auditoria.php`, el mapa y el reporte.
No llama a proveedores de IA ni cambia `celda_matriz`. La auditoría recorre las
nueve combinaciones de `FAMILIAS_FUNCIONALES` y `NIVELES_CARGO`, usando las
afirmaciones no históricas con `vigencia = vigente` y los cargos de la
organización del expediente.

Los estados visibles son `No aplica`, `Sin evidencia`, `Solo sugerida`,
`Evidencia parcial` y `Con evidencia del cliente`. Una celda se toma como no
aplicable si su prioridad en `celda_matriz` es `No aplica` o `No aplicable`;
la tabla actual conserva `prioridad` como marca y no requiere una columna
nueva. Las afirmaciones con estado `Sin evidencia` o `Descartado` no aportan
evidencia. La confirmación del cliente o la corroboración independiente
vigente satisface el estado de cobertura completa. Los otros estados activos
distintos de sugerencia/conflicto se presentan como evidencia parcial para no
elevarlos a confirmación del cliente.

Las tareas correctivas incluyen las búsquedas bilingües de las celdas críticas
del D0:

| Celda | Consulta en español | Consulta en inglés |
|---|---|---|
| C1 · Compras / Jefatura-Superintendencia | `"Minera Las Bambas" superintendencia compras abastecimiento` | `"Las Bambas" procurement superintendent supply chain` |
| C2 · Compras / Profesional | `"Minera Las Bambas" comprador senior materiales portal proveedores` | `"Las Bambas" senior buyer materials supplier portal` |
| C3 · Usuario técnico / Jefatura-Superintendencia | `"Minera Las Bambas" superintendencia mantenimiento planta concentradora` | `"Las Bambas" plant maintenance superintendent concentrator` |

Si no hay vacíos, la página, el mapa y la respuesta API muestran exactamente:

> Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos

`auditor.php?simular_completo=1` y `mapa.php?simular_completo=1` asignan
cobertura completa únicamente en memoria y permiten comprobar ese cierre sin
modificar filas. Ambas vistas muestran el botón **Volver a auditoría real**.
El alias `simular_todo=1` se conserva por compatibilidad. Al seleccionar una
celda en el mapa se listan sus cargos y afirmaciones y se enlaza cada cargo con P3.

### Importación de plan R01 (Ruta B)

El usuario genera el JSON en el agente de Visual Studio Code, lo pega en
`app/plan_r01.php`, revisa la vista previa y confirma con **Aceptar plan**. PHP
valida antes de mostrar o guardar. `plan_r01` debe contener entre 5 y 8 pasos
y cubrir los seis hitos identificados por `registro`, `categoria`,
`interlocutor`, `presentacion`, `evaluacion` y `cotizacion`. Cada paso incluye
un `paso` consecutivo, `hito`, `accion`, `cargo_o_canal`, `pertinencia`,
`confianza`, `afirmaciones_citadas`, `es_verificacion` y `simulado`.
Pertinencia y confianza son campos separados con los valores `alta`, `media` o
`baja`; las citas son IDs positivos de afirmaciones existentes y no históricas.
La advertencia obligatoria es `El plan no garantiza una solicitud de cotización.`

La tabla cabecera `plan_r01` guarda `vacios_que_limitan_el_plan` y
`advertencia`; `plan_r01_accion` conserva cada paso, hito, IDs citados,
indicadores booleanos y estado inicial `pendiente`. La transacción solo se
ejecuta al confirmar el plan. `reporte_r01.php` reúne la ficha, mapa 3×3,
vacíos, plan y citas en una vista preparada para imprimir como PDF.

### Informes de n8n y actualización de esquema

`app/api/informe.php` acepta POST JSON, form-data o form-urlencoded, requiere
un resumen UTF-8 no vacío de hasta 1000 caracteres y `total_vacios` entre 0 y
9; guarda el resumen como texto parametrizado y responde `{"ok":true}`.
`app/api/auditoria.php` responde JSON e incluye `simular_completo=1` para la
prueba de cierre; también acepta el alias anterior `simular_todo=1`.

`informe_auditoria`, `plan_r01` y `plan_r01_accion` están en
`database/schema.sql` para instalaciones limpias y en
`database/day5-migration.sql` como DDL idempotente para una base existente.
