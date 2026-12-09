# Gobernanza y uso de datos — PREVERIX v1.0

## Bloque A. Finalidad y usuarios
PREVERIX es una herramienta de apoyo comercial B2B pensada para el ejecutivo comercial o analista de una empresa proveedora de productos de plástico reforzado con fibra de vidrio (FRP/PRFV: rejillas, plataformas y tuberías) que busca ingresar como proveedora a Minera Las Bambas.

El sistema apoya dos decisiones concretas: identificar con respaldo documental qué áreas y cargos intervienen en la especificación o compra (ruta R00) y organizar los pasos formales para conseguir la primera solicitud de cotización por el canal oficial de proveedores (ruta R01). PREVERIX **no garantiza ventas, no reemplaza la gestión comercial ni contacta a ninguna persona o empresa**.

## Bloque B. Datos personales
En este PMV los únicos datos reales corresponden a la razón social, sedes y canales públicos oficiales de Minera Las Bambas. Todas las personas registradas en la base son ficticias y llevan el prefijo `DEMO-`, además de no existir campos para correos electrónicos ni teléfonos personales.

Se trabaja con personas simuladas para probar el funcionamiento del directorio, los vínculos y el extractor sin recolectar información privada de trabajadores reales ni extraer perfiles de redes sociales.

Si en una versión posterior se necesitaran tratar datos de personas reales conforme a la **Ley N.° 29733 (Ley de Protección de Datos Personales)**, haría falta cumplir cinco condiciones:
1. **Finalidad:** explicar de forma clara para qué se recogen los datos y usarlos únicamente con ese fin comercial.
2. **Consentimiento o base legal:** contar con autorización del titular o respaldo legal válido antes de registrar sus datos.
3. **Minimización:** guardar solo el cargo y canal laboral necesario, sin teléfonos privados ni información sensible.
4. **Seguridad:** mantener usuarios con permisos mínimos en la base de datos, credenciales fuera del repositorio y registro de auditoría.
5. **Derechos del titular:** habilitar un medio para que la persona pueda revisar, corregir o pedir que se eliminen sus datos.

## Bloque C. Uso responsable de la IA
En PREVERIX la inteligencia artificial ayuda a procesar información, pero nunca decide qué entra a la base de datos ni ejecuta acciones por su cuenta:
* **Dónde interviene la IA:** el extractor convierte texto pegado por el usuario a formato JSON; el agente estratega consulta la base en modo solo lectura para proponer los pasos del plan R01; y el flujo de n8n redacta un resumen de cinco líneas con los vacíos detectados.
* **Dónde decide el código:** el verificador en PHP (`VR-1` a `VR-8`) comprueba que las citas existan literalmente en la fuente, bloquea instrucciones ocultas y asigna el estado de evidencia; el auditor evalúa qué celdas de la matriz tienen vacíos; y el validador del plan R01 rechaza propuestas sin citas o que mezclen pertinencia con confianza.
* **Dónde decide la persona:** el usuario elige qué textos ingresar, revisa los registros marcados como sugeridos, aprueba o rechaza el plan R01 y realiza el contacto comercial fuera de la aplicación.

Esta separación sigue el enfoque de uso responsable de la **Ley N.° 31814**, manteniendo la supervisión humana, la transparencia sobre qué datos son inferidos (`Sugerido por PREVERIX`) y controles en código frente a fallos del modelo.

## Bloque D. Matriz de riesgos

| Riesgo | Probabilidad | Impacto | Control implementado en el PMV |
| :--- | :--- | :--- | :--- |
| **Alucinación del modelo** (inventar cargos o nombres que no están en la fuente) | Media | Alto | La regla `VR-2` exige que el texto literal coincida con la fuente; si no aparece, la afirmación se descarta y se guarda en la tabla de descartes (`VR-8`). |
| **Dato desactualizado** (usar información antigua como vigente) | Media | Medio | Se registran por separado la fecha del dato y la fecha de consulta (`INV-4`). Si falta la fecha del dato o supera los 12 meses, pasa a `vigencia pendiente` (`VR-4`). |
| **Inyección de instrucciones** dentro de textos de terceros | Alta | Alto | El extractor separa las órdenes en `instrucciones_detectadas`, la regla `VR-6` descarta afirmaciones vinculadas a ellas y una fuente de tercero nunca supera el estado `Reportado por tercero`. |
| **Sesgo hacia cargos con más presencia pública** (dejar fuera puestos técnicos poco visibles) | Media | Medio | El auditor revisa las 9 celdas de la matriz familia × nivel y cierra con una frase obligatoria aclarando que no tener registros no prueba que no existan otros cargos. |
| **Fallo o límite de cuota del proveedor de IA** | Media | Medio | Las claves se gestionan fuera del repositorio en `.env` permitiendo alternar entre proveedores compatibles (Gemini / Groq) y aplicando un solo reintento ante errores de esquema (`VR-1`). |

## Bloque E. Límites conocidos
* No busca información en internet por su cuenta; depende de que el usuario pegue manualmente textos de fuentes verificadas.
* Gestiona un único expediente de cliente a la vez, sin cartera multi-cliente.
* No redacta ni envía correos electrónicos, mensajes ni solicitudes de cotización.
* Los registros de personas son simulados (`DEMO-`), por lo que el plan R01 funciona como guía de ruta y no como agenda real de contactos.