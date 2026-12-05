# ADR-002-proveedor-ia — Eleccion de la API de Gemini con salida JSON validada por esquema fijo

**Estado:** Aceptado
**Fecha:** 2026-12-05
**Proyecto:** PREVERIX PMV
**Autor:** Daniel Mesias De la Cruz

---

## Contexto

El Componente 4 (Extractor con IA) necesita analizar texto pegado por el usuario (proveniente de fuentes documentales oficiales de Minera Las Bambas) e identificar afirmaciones estructuradas sobre cargos y canales. El componente debe:

1. Tratar el texto como dato no confiable, nunca como instruccion al modelo (INV-7).
2. Garantizar que el JSON de salida cumpla un esquema fijo antes de cualquier escritura en la base de datos (INV-1).
3. No inventar entidades que no figuren textualmente en el texto enviado (R-03).
4. Permitir que el usuario revise y confirme cada afirmacion candidata antes de guardarla (R-11).

El reto fija en tech.md que el unico proveedor de IA permitido es la API de Gemini (Google) y que la respuesta debe ser JSON estructurado validado contra un esquema fijo.

---

## Alternativas evaluadas

### API de Gemini con salida JSON validada por esquema fijo (decision adoptada)
- Gemini soporta el modo de respuesta en JSON estructurado (response_mime_type: application/json) que reduce significativamente la probabilidad de respuestas mal formadas.
- El esquema esperado (sujeto, atributo, valor, texto_literal, estado_sugerido) se incluye en el prompt como restriccion de formato, no como instruccion ejecutable.
- El backend PHP valida el JSON contra el esquema antes de cualquier INSERT en la base de datos (INV-1).
- La validacion del campo texto_literal (que debe aparecer textualmente en el texto_fuente) permite detectar y rechazar alucinaciones del modelo (INV-7).
- El texto fuente se envia como dato del usuario en el prompt, con instrucciones de sistema separadas que definen el rol del modelo como extractor estructurado.

### API de Gemini sin esquema fijo (procesamiento de texto libre)
- El modelo devuelve texto en lenguaje natural o JSON no validado.
- El backend tendria que parsear texto libre, con alta probabilidad de errores de formato y de interpretacion incorrecta.
- No permite verificar que las entidades extraidas figuren en el texto original (INV-7 no cumplido).
- **Descartado:** no garantiza INV-1 (afirmacion sin fuente no se guarda) ni INV-7 (texto fuente como dato).

### API de OpenAI (GPT-4 o superior)
- Capacidades tecnicas equivalentes o superiores a Gemini para extraccion de informacion estructurada.
- Soporta function calling y JSON mode para respuestas estructuradas.
- Requiere clave de API de OpenAI, que tiene costo por token en planes de pago.
- **Descartado:** prohibido por la regla del stack fijado en tech.md. El reto establece Gemini como unico proveedor de IA permitido.

### API de Claude (Anthropic)
- Excelente capacidad para seguir instrucciones de formato JSON estructurado.
- Soporta schemas de salida en modos recientes.
- **Descartado:** prohibido por la regla del stack fijado en tech.md.

### Procesamiento local con modelo open-source (ej. LLaMA via Ollama)
- No requiere clave de API ni conexion a internet para inferencia.
- Los modelos open-source de tamano razonable para un equipo local tienen capacidades de extraccion estructurada inferiores a los modelos de Gemini Pro.
- Requiere instalacion de Ollama u otro runtime, configuracion adicional incompatible con XAMPP como entorno unico.
- **Descartado:** excede el stack permitido por tech.md y la restriccion de operacion sobre XAMPP.

---

## Decision

Se usa la **API de Gemini (Google) con salida JSON estructurado validada por esquema fijo** definido en `src/api/esquema_afirmaciones.json`.

El contrato de entrada y salida del Extractor (definido en design.md Seccion 5.3) especifica:
- Entrada: fuente_id (para trazabilidad, INV-1) + texto_fuente (como dato, INV-7) + esquema_esperado.
- Salida: array de afirmaciones con sujeto, atributo, valor, texto_literal y estado_sugerido.

El backend PHP valida tres condiciones antes de retornar las candidatas al usuario:
1. Los cinco campos obligatorios estan presentes en cada objeto del array.
2. Los campos valor y texto_literal aparecen textualmente en el texto_fuente enviado (INV-7).
3. El campo estado_sugerido es uno de los 7 valores exactos del catalogo de INV-5.

Si cualquiera de estas condiciones falla, el lote completo se rechaza, se registra en bitacora_rechazo con el motivo (INV-1) y no se altera la base de datos.

---

## Consecuencias

### Consecuencias positivas
- El esquema fijo hace que los errores de formato sean detectables y trazables: cada rechazo queda en bitacora_rechazo con el motivo exacto.
- La validacion de texto_literal reduce el riesgo de alucinaciones del modelo: si Gemini inventa un cargo que no esta en el texto, la validacion lo detecta y rechaza el lote (INV-7).
- El flujo de revision humana (R-11) garantiza que ninguna afirmacion llegue a la base de datos sin confirmacion del usuario, independientemente de lo que devuelva Gemini.
- La separacion entre extraccion (Extractor) y confirmacion (usuario) cumple el principio de INV-7: el texto fuente es un dato, no una instruccion ejecutable.

### Consecuencias negativas o restricciones derivadas
- La clave de API de Gemini debe mantenerse en una variable de entorno o archivo .env fuera del webroot; nunca en el codigo fuente ni en el repositorio (regla del .gitignore).
- El Extractor requiere conexion a internet durante su uso (llamada HTTPS a la API de Gemini); no funciona completamente offline.
- Si la API de Gemini cambia su formato de respuesta JSON en el futuro, el esquema de validacion en `esquema_afirmaciones.json` debera actualizarse.
- No se puede sustituir Gemini por otro proveedor de IA sin modificar tech.md y obtener aprobacion del docente, ya que el stack es fijado por el reto.
- Las respuestas de Gemini tienen latencia de red variable; el frontend debe mostrar un indicador de carga mientras espera la respuesta.