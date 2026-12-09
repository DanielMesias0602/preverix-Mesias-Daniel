# Despliegue

## Dirección pública

- **URL de producción:** https://preverix-mesias.infinityfreeapp.com

## Opción elegida

- **Opción 1:** hosting gratuito con PHP y MySQL en **InfinityFree**.
- **Base de datos:** `if0_43657810_preverix_db` con usuario restringido propio del hosting (`if0_43657810`, distinto de `root`).

## Pasos seguidos

1. Se subió el contenido de `app/` a la raíz `htdocs/` del hosting para servir la aplicación directamente desde el dominio principal (`index.php`, vistas, `style.css`, JS y `api/`), junto con `prompts/extractor_v1.md`.
2. Se configuraron las credenciales fuera del repositorio: `config.php` con los datos de MySQL del panel de InfinityFree y `.env` protegido mediante `.htaccess` para impedir su lectura por HTTP.
3. Se ajustó `app/extractor_ai.php` para resolver `.env` y `prompts/extractor_v1.md` desde `__DIR__` al quedar en la raíz `htdocs/`.
4. Se importó el esquema (`database/schema.sql`) y los datos iniciales `DEMO` (`database/seed.sql`) en **3 bloques** respetando las dependencias de claves foráneas.
5. Se validó la carga pública desde una ventana de incógnito (**prueba F4**) comprobando los datos `DEMO`.
6. Se verificaron las llamadas salientes vía cURL desde `extraer.php` hacia la API de Groq (`groq:openai/gpt-oss-20b`).

## Problemas encontrados

- **Error `#1451` de claves foráneas al importar tablas en orden alfabético:** al intentar recrear o limpiar tablas en orden alfabético, MySQL bloqueó las operaciones por restricciones referenciales. **Solución:** se ordenó el borrado y la creación en 3 bloques de tablas hijas a padres (y viceversa en la creación).
- **Etiqueta fija `"Entorno local"` en `app/header.php`:** el indicador superior mostraba `"Entorno local"` también en producción. **Solución:** se actualizó `app/header.php` para detectar `$_SERVER['HTTP_HOST']` (mostrando `"Entorno local"` en `localhost` / `127.0.0.1` y `"Entorno en la nube"` en cualquier otro dominio, escapado con `htmlspecialchars`).

## Alcance de componentes locales (MCP y n8n)

- **Declaración explícita:** el servidor MCP local (`mcp/servidor.py`) y el flujo de `n8n` (`n8n/flujo_auditoria.json`) permanecen en entorno local debido al bloqueo anti-bots de InfinityFree sobre peticiones entrantes sin navegador, tal como autoriza la sección 7 de la guía.
