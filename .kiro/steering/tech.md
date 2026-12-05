---
inclusion: always
---

# tech.md — Stack tecnologico de PREVERIX

## Stack obligatorio (no se puede cambiar)

Este archivo define el stack fijado por el Reto PREVERIX. Cualquier decision tecnica que se aparte de estas herramientas queda fuera del alcance del PMV y debe rechazarse durante el desarrollo.

### Backend y base de datos
- **PHP** — lenguaje del servidor. Prohibido usar Laravel, Symfony, CodeIgniter u otro framework PHP.
- **MySQL** — unica base de datos permitida. Prohibido usar PostgreSQL, SQLite, MongoDB u otro motor.
- **XAMPP** — entorno local de desarrollo (Apache + MySQL + PHP). La aplicacion debe funcionar sobre XAMPP sin configuracion adicional de servidor.

### Frontend
- **HTML** — estructura de las vistas.
- **CSS** — estilos. Prohibido usar Tailwind, Bootstrap u otro framework CSS.
- **JavaScript** — interactividad del lado del cliente. Prohibido usar React, Vue, Angular u otro framework JS.
Todo el frontend se construye con HTML, CSS y JS nativos del navegador.

### Inteligencia Artificial
- **API de Gemini (Google)** — unico proveedor de IA permitido. Se invoca desde PHP en el backend.
- La respuesta de Gemini debe ser **JSON estructurado** validado contra un esquema fijo antes de guardarse en la base de datos.
- El texto fuente se trata como dato, no como instruccion: el backend rechaza cualquier JSON que incluya cargos o personas que no figuren textualmente en el texto enviado.

### Automatizacion y flujos
- **n8n** — plataforma de automatizacion para el Componente 6 (Agente estratega). Se usa para leer evidencias vigentes y exportar el reporte de accion.

### Servidor MCP
- **Python** — lenguaje del servidor MCP.
- El servidor MCP es de **solo lectura**: expone los datos de la base para que un agente externo los consulte, pero no puede escribir ni modificar registros.
- Prohibido que el servidor MCP ejecute operaciones de escritura sobre la base de datos.

### Control de versiones y documentacion
- **GitHub** — repositorio unico del proyecto.
- **Diagramas Mermaid** — formato obligatorio para todos los diagramas tecnicos (entidad-relacion, flujos, arquitectura). Prohibido usar draw.io, Lucidchart u otra herramienta externa de diagramas.

## Prohibiciones explicitas

| Prohibido | Razon |
|---|---|
| Cualquier framework PHP (Laravel, Symfony, etc.) | Regla del reto: PHP puro sobre XAMPP |
| Cualquier framework CSS (Tailwind, Bootstrap, etc.) | Regla del reto: HTML/CSS/JS nativos |
| Cualquier framework JS (React, Vue, Angular, etc.) | Regla del reto: HTML/CSS/JS nativos |
| Bases de datos distintas a MySQL | Regla del reto: MySQL sobre XAMPP |
| Proveedor de IA distinto a Gemini | Regla del reto |
| Scraping web automatizado | Regla del reto y control de calidad de fuentes |
| Escritura desde el servidor MCP | El MCP es de solo lectura |
| Envio automatico de mensajes o correos al cliente objetivo | Prohibido por regla del reto |