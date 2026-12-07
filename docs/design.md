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
la documentación. La consulta MCP y la prueba negativa de `INSERT` validan el
límite efectivo del motor, no una simulación de permisos en la aplicación.
