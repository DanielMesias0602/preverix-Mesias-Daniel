-- Script de creación de usuario dedicado para despliegue de la aplicación PREVERIX (S4)
-- Sustituir la contraseña de ejemplo antes de ejecutar en el servidor de producción.

CREATE USER IF NOT EXISTS 'preverix_app'@'localhost' IDENTIFIED BY 'CAMBIAR_PASSWORD_SEGURA_APP';

GRANT SELECT, INSERT, UPDATE ON preverix.* TO 'preverix_app'@'localhost';

-- Usuario de solo lectura para el servidor MCP (opcional si aún no fue creado)
CREATE USER IF NOT EXISTS 'preverix_mcp'@'localhost' IDENTIFIED BY 'CAMBIAR_PASSWORD_SEGURA_MCP';

GRANT SELECT ON preverix.* TO 'preverix_mcp'@'localhost';

FLUSH PRIVILEGES;
