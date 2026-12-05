---
inclusion: always
---

# product.md — Contexto de producto PREVERIX

## Que es PREVERIX

PREVERIX es un sistema de inteligencia comercial B2B construido como PMV academico en el Reto PREVERIX (Curso de Inteligencia Artificial, VI Ciclo, UNDC 2026-II). Su proposito es ayudar al ejecutivo comercial o analista B2B de un proveedor a identificar con evidencia oficial los cargos relevantes, los canales de homologacion y las rutas de accion necesarias para entrar como proveedor homologado a Minera Las Bambas (Peru).

El proveedor ofrece productos de plastico reforzado con fibra de vidrio (FRP/PRFV): rejillas, plataformas y tuberias. Nunca ha vendido a este cliente, asi que comienza desde cero.

## Usuario principal

Ejecutivo comercial o analista B2B del proveedor. Opera el sistema para construir un mapa de la organizacion del cliente, respaldar cada afirmacion con fuente, y derivar un plan de accion verificable hacia la primera cotizacion formal (RFQ).

## Rutas del PMV

| Ruta | Nombre | Hito de exito |
|---|---|---|
| R00 | Conocer la organizacion | Cargo o canal pertinente identificado con evidencia oficial |
| R01 | Conseguir la primera cotizacion | Primera solicitud de cotizacion (RFQ) recibida por via oficial |

Ambas rutas son secuenciales: R01 no puede iniciarse sin que R00 tenga al menos un cargo con evidencia vigente y fuente oficial.

## Los seis componentes del PMV (Seccion C del D0)

### Componente 1 — Ficha de expediente
Formulario y vista unica con los datos del cliente (Minera Las Bambas), la oferta del proveedor (FRP/PRFV), la ruta activa (R00 o R01) y el objetivo del expediente.

Fuera del alcance: gestion multi-cliente simultanea y carteras masivas (excede el limite de tiempo y la regla del reto).

### Componente 2 — Base de evidencias
Tablas relacionales separadas en MySQL para organizacion, cargo, persona, vinculo, fuente, afirmacion, expediente, celda_matriz y accion, con doble fecha (fecha del dato y fecha de consulta).

Fuera del alcance: extraccion automatica de perfiles de redes sociales o correos personales (prohibido por Ley N 29733 y regla 2.8).

### Componente 3 — Directorio y mapa
Listado jerarquico y funcional que muestra cada cargo y dato con su estado de evidencia, estado de vigencia y motivo de descarte si aplica.

Fuera del alcance: organigrama grafico interactivo complejo (se prioriza trazabilidad tabular por restriccion de tiempo).

### Componente 4 — Extractor con IA
Modulo con API de Gemini que recibe texto pegado por el usuario y devuelve afirmaciones estructuradas en JSON validado contra un esquema fijo.

Fuera del alcance: rastreo web autonomo o scraping masivo (excluido por regla del reto y necesidad de control de calidad de fuentes).

### Componente 5 — Auditor
Proceso que contrasta las nueve celdas de la matriz de investigacion (3 familias x 3 niveles) contra los registros vigentes en la base y reporta que celdas no tienen evidencia registrada.

Fuera del alcance: auditoria continua en tiempo real en segundo plano (se ejecuta bajo demanda para simplificar el PMV).

### Componente 6 — Agente estratega
Flujo (n8n) que lee las evidencias vigentes, sugiere los pasos del plan R01 y exporta el reporte de accion en PDF o Markdown.

Fuera del alcance: redaccion o envio automatico de correos y mensajes a la empresa cliente (prohibido por regla del reto).

## Lo que queda fuera del alcance del PMV

- Gestion de multiples expedientes simultaneos o carteras masivas de clientes.
- Extraccion automatica de datos desde redes sociales (LinkedIn, etc.) o correos personales.
- Scraping web autonomo de cualquier tipo.
- Organigrama grafico interactivo.
- Auditoria continua en segundo plano.
- Envio automatico de mensajes, correos o contactos a la empresa cliente.
- Venta garantizada: el hito de R01 es recibir el RFQ, no cerrar la venta.