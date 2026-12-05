# ADR-001-motor-bd — Eleccion de MySQL sobre XAMPP como motor relacional

**Estado:** Aceptado
**Fecha:** 2026-12-05
**Proyecto:** PREVERIX PMV
**Autor:** Daniel Mesias De la Cruz

---

## Contexto

PREVERIX necesita un motor de base de datos relacional que almacene las 10 tablas del PMV con soporte completo de claves foraneas con ON DELETE RESTRICT, tipos de dato DATE y DATETIME para las fechas de consulta y del dato (INV-4), y control de transacciones para garantizar las operaciones de versionado de afirmaciones (INV-6).

El entorno de desarrollo y presentacion es un equipo local con Windows. El reto establece que la aplicacion debe correr sobre XAMPP sin configuracion adicional de servidor. No se dispone de infraestructura en la nube ni de acceso a servidores remotos durante el desarrollo del PMV.

El equipo de desarrollo tiene experiencia previa con PHP y MySQL sobre XAMPP en el contexto del curso de Inteligencia Artificial de la UNDC.

---

## Alternativas evaluadas

### MySQL 8 sobre XAMPP (decision adoptada)
- Se instala junto con Apache y PHP en un paquete unico (XAMPP).
- Soporta FK con ON DELETE RESTRICT, transacciones InnoDB, tipos DATE y DATETIME, prepared statements via la extension MySQLi de PHP.
- El esquema DDL es portable: schema.sql puede ejecutarse en cualquier instancia MySQL 8 compatible.
- Sin costo de licencia para uso academico.
- Amplia documentacion en espanol disponible para el nivel del curso.

### PostgreSQL
- Motor mas robusto con soporte nativo de tipos JSON y arrays.
- Requiere instalacion separada de XAMPP o uso de una distribucion diferente (ej. MAMP o instalacion manual).
- La extension de PHP para PostgreSQL (pgsql o PDO_pgsql) no viene habilitada por defecto en XAMPP.
- Excede la restriccion del reto: la regla del stack fijado en tech.md establece MySQL como unico motor permitido.
- **Descartado:** incompatible con la restriccion del reto.

### SQLite
- Base de datos embebida, sin servidor separado.
- No requiere XAMPP ni configuracion de red.
- No soporta ALTER TABLE con restricciones FK en versiones antiguas; el soporte de FK requiere activacion explicita con PRAGMA foreign_keys = ON en cada conexion.
- Las transacciones concurrentes con multiples escrituras pueden producir bloqueos de archivo (limitacion de escritura unica).
- No escala si el PMV crece a un entorno multiusuario.
- **Descartado:** soporte limitado de FK y no es el motor especificado en el reto.

### MongoDB (documento NoSQL)
- No es un motor relacional; no soporta FK declarativas ni transacciones ACID nativas en versiones anteriores a 4.0.
- El modelo de datos de PREVERIX es fuertemente relacional (10 tablas con FK cruzadas, invariantes de integridad referencial).
- Requiere un driver PHP separado y configuracion adicional incompatible con XAMPP estandar.
- **Descartado:** modelo no relacional incompatible con los requisitos de integridad del PMV y prohibido por tech.md.

---

## Decision

Se usa **MySQL 8 sobre XAMPP** como unico motor de base de datos del PMV PREVERIX.

Razon principal: es el unico motor que cumple simultaneamente las tres restricciones del reto (stack fijado en tech.md, operacion sobre XAMPP y soporte completo de FK con ON DELETE RESTRICT) y cubre todos los invariantes de integridad del modelo de datos (INV-1 a INV-8).

---

## Consecuencias

### Consecuencias positivas
- El entorno de desarrollo es reproducible en cualquier equipo con XAMPP instalado, sin pasos adicionales de configuracion.
- Las 10 tablas del PMV con sus FK se declaran en un unico archivo schema.sql ejecutable directamente desde la linea de comandos de XAMPP.
- Las transacciones InnoDB garantizan el versionado atomico de afirmaciones (INV-6): el INSERT de la nueva version y el UPDATE de es_historico en la version anterior ocurren dentro de la misma transaccion.
- Los prepared statements de MySQLi previenen inyeccion SQL sin necesidad de un ORM externo.

### Consecuencias negativas o restricciones derivadas
- La aplicacion solo puede ejecutarse localmente sobre XAMPP; para un entorno productivo seria necesario migrar a un servidor MySQL remoto (fuera del alcance del PMV).
- No se puede usar PostgreSQL ni ninguna otra base de datos, aunque en el futuro el proyecto creciera y necesitara tipos de dato mas avanzados (ej. arrays, JSON nativo).
- El esquema debe mantener todos los nombres de columnas en espanol snake_case; no se puede usar un ORM que genere nombres automaticamente en ingles (restriccion RNF-05).