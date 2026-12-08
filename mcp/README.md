# Servidor MCP de PREVERIX

Servidor local de solo lectura sobre `preverix_db`, usando el transporte `stdio`.
Lee `DB_HOST`, `DB_PORT` y `DB_NAME` desde el `.env` de la raíz del proyecto;
si faltan, usa `127.0.0.1:3307` y `preverix_db`. La conexión usa
`MCP_DB_USER` y `MCP_DB_PASS` (por defecto, el usuario `preverix_mcp`).
Configura esas credenciales en `.env`; el servidor requiere que ese usuario
tenga únicamente `SELECT` sobre `preverix_db.*`.

Herramientas: `resumen_expediente`, `buscar_cargos`, `detalle_cargo`,
`listar_personas`, `consultar_afirmaciones`, `ver_afirmaciones`, `ver_vacios` y
`ver_expediente`. `ver_vacios` replica los estados, motivos, tareas correctivas
y frase de cierre de `app/auditor.php`; `ver_expediente` devuelve la ficha y las
seis acciones R01 con sus estados actuales.

`ejecutar_sql` acepta únicamente una sentencia `SELECT`. Rechaza localmente
cualquier otra sentencia, incluso DML, DDL, consultas múltiples, comentarios o
lecturas que intenten bloquear o exportar datos. Ninguna herramienta MCP
escribe en la base de datos.

## Instalación y ejecución

Desde PowerShell y la raíz del proyecto, copia `.env.example` a `.env` y
configura localmente `DB_PORT=3307`, `DB_NAME=preverix_db`,
`MCP_DB_USER=preverix_mcp` y la contraseña que tenga asignada esa cuenta:

```powershell
Copy-Item .env.example .env
```

La cuenta debe tener únicamente `SELECT` sobre `preverix_db.*`. Las claves
`GEMINI_API_KEY` y `GROQ_API_KEY` no son necesarias para el servidor MCP ni
para `--test`; las pruebas MCP no llaman a APIs externas.

Crea un entorno virtual e instala las dependencias:

```powershell
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r mcp\requirements.txt
.\.venv\Scripts\python.exe mcp\servidor.py --test
```

Para iniciar el servidor MCP:

```powershell
.\.venv\Scripts\python.exe mcp\servidor.py
```

Las consultas se validan como `SELECT` y se ejecutan en una sesión marcada
`READ ONLY`; además, la cuenta MySQL debe tener únicamente `SELECT` sobre
`preverix_db.*`. `ejecutar_sql` aplica la misma validación antes de abrir la
conexión, por lo que las escrituras no se envían a MySQL.

## Configuración local de Visual Studio Code

La carpeta `.vscode/` está ignorada por Git. Crea localmente
`.vscode/mcp.json` en la raíz del proyecto con este contenido:

```json
{
  "servers": {
    "preverix": {
      "type": "stdio",
      "command": "${workspaceFolder}\\.venv\\Scripts\\python.exe",
      "args": [
        "${workspaceFolder}\\mcp\\servidor.py"
      ]
    }
  }
}
```

Ese archivo es local y no se distribuye al clonar; las instrucciones anteriores
permiten levantar y probar el servidor MCP sin él.

El esquema actual no incluye una tabla `auditoria`; el detalle de cargo lo
indica explícitamente y devuelve el historial como no disponible.
