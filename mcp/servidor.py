from __future__ import annotations

import argparse
import asyncio
import inspect
import os
import re
from datetime import date, datetime
from decimal import Decimal
from pathlib import Path
from typing import Any, Sequence

import pymysql
from mcp.server.fastmcp import FastMCP
from pymysql.cursors import DictCursor


PROJECT_ROOT = Path(__file__).resolve().parents[1]
WRITE_SQL_PATTERN = re.compile(
    r"\b(?:INSERT|UPDATE|DELETE|REPLACE|MERGE|CREATE|ALTER|DROP|TRUNCATE|"
    r"CALL|DO|LOAD|GRANT|REVOKE|SET)\b",
    re.IGNORECASE,
)
WRITE_TOOL_WORDS = ("crear", "actualizar", "eliminar", "insertar", "borrar")
READ_ONLY_ANNOTATIONS = {
    "readOnlyHint": True,
    "destructiveHint": False,
    "idempotentHint": True,
    "openWorldHint": False,
}
FAMILIAS_FUNCIONALES = ("Compras", "Contratos", "Usuario técnico")
NIVELES_CARGO = ("Gerencia", "Jefatura/Superintendencia", "Profesional")
AUDITOR_CIERRE_SIN_VACIOS = (
    "Sin vacíos detectados en las fuentes registradas; "
    "esto no prueba que no existan otros cargos"
)


def _read_dotenv() -> dict[str, str]:
    values: dict[str, str] = {}
    env_path = PROJECT_ROOT / ".env"
    if not env_path.is_file():
        return values

    for raw_line in env_path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#"):
            continue
        if line.startswith("export "):
            line = line[7:].lstrip()
        key, separator, value = line.partition("=")
        if not separator:
            continue
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in {"'", '"'}:
            value = value[1:-1]
        else:
            value = value.split(" #", 1)[0].strip()
        values[key.strip()] = value
    return values


_DOTENV = _read_dotenv()


def _setting(names: Sequence[str], default: str) -> str:
    for name in names:
        value = os.environ.get(name)
        if value is not None:
            return value
        value = _DOTENV.get(name)
        if value is not None:
            return value
    return default


def _database_config() -> dict[str, Any]:
    raw_port = _setting(("DB_PORT", "MYSQL_PORT"), "3307")
    try:
        port = int(raw_port)
    except ValueError as error:
        raise ValueError("DB_PORT debe ser un número entero.") from error
    if not 1 <= port <= 65535:
        raise ValueError("DB_PORT debe estar entre 1 y 65535.")

    user = _setting(("MCP_DB_USER",), "preverix_mcp") or "preverix_mcp"
    if user != "preverix_mcp":
        raise ValueError("El servidor MCP solo puede usar la cuenta preverix_mcp.")

    return {
        "host": _setting(("DB_HOST", "MYSQL_HOST"), "127.0.0.1"),
        "port": port,
        "database": _setting(
            ("DB_NAME", "DB_DATABASE", "MYSQL_DATABASE"), "preverix_db"
        ),
        "user": user,
        "password": _setting(("MCP_DB_PASS",), ""),
        "charset": "utf8mb4",
        "cursorclass": DictCursor,
        "autocommit": False,
        "connect_timeout": 5,
    }


def _validate_select(sql: str) -> None:
    if not isinstance(sql, str):
        raise TypeError("La consulta debe ser texto.")
    statement = sql.strip()
    if not re.match(r"\ASELECT\b", statement, re.IGNORECASE):
        raise ValueError("Solo se permiten sentencias SELECT.")
    if ";" in statement or any(
        marker in statement for marker in ("--", "/*", "*/", "#")
    ):
        raise ValueError("No se permiten múltiples sentencias ni comentarios SQL.")
    if WRITE_SQL_PATTERN.search(statement):
        raise ValueError("La consulta contiene una operación no permitida.")
    if re.search(
        r"\bINTO\b|\bFOR\s+UPDATE\b|\bLOCK\s+IN\s+SHARE\s+MODE\b|:=|@",
        statement,
        re.IGNORECASE,
    ):
        raise ValueError("La consulta SELECT intenta modificar o bloquear datos.")


def _json_safe(value: Any) -> Any:
    if isinstance(value, (datetime, date)):
        return value.isoformat()
    if isinstance(value, Decimal):
        return str(value)
    if isinstance(value, dict):
        return {key: _json_safe(item) for key, item in value.items()}
    if isinstance(value, (list, tuple)):
        return [_json_safe(item) for item in value]
    return value


def _execute_select(sql: str, parameters: Sequence[Any] = ()) -> list[dict[str, Any]]:
    _validate_select(sql)
    connection = pymysql.connect(**_database_config())
    try:
        with connection.cursor() as cursor:
            cursor.execute("SET SESSION TRANSACTION READ ONLY")
            cursor.execute(sql, tuple(parameters))
            return [_json_safe(row) for row in cursor.fetchall()]
    finally:
        connection.close()


def _count_rows(table: str) -> int:
    allowed_tables = {"cargo", "persona", "vinculo", "fuente"}
    if table not in allowed_tables:
        raise ValueError("Tabla de conteo no permitida.")
    rows = _execute_select(f"SELECT COUNT(*) AS total FROM {table}")
    return int(rows[0]["total"])


def _clean_filter(value: str, name: str, max_length: int = 255) -> str:
    if not isinstance(value, str):
        raise TypeError(f"{name} debe ser texto.")
    value = value.strip()
    if len(value) > max_length:
        raise ValueError(f"{name} excede {max_length} caracteres.")
    return value


def _vigencia_filter(value: str) -> str:
    normalized = _clean_filter(value, "vigencia", 50).casefold()
    if not normalized:
        return ""
    aliases = {
        "vigente": "vigente",
        "pendiente": "pendiente",
        "historica": "historica",
        "histórica": "historica",
        "vencido": "historica",
        "vigencia pendiente": "pendiente",
    }
    if normalized not in aliases:
        raise ValueError("vigencia debe ser vigente, pendiente o historica.")
    return aliases[normalized]


def _cargo_vigencia_sql() -> str:
    return """COALESCE(
        (SELECT a.vigencia FROM afirmacion a
         WHERE a.cargo_id = c.id AND a.estado_evidencia <> 'Descartado'
         ORDER BY a.id DESC LIMIT 1),
        CASE c.estado_vigencia
            WHEN 'Vigente' THEN 'vigente'
            WHEN 'Vigencia pendiente' THEN 'pendiente'
            ELSE 'historica'
        END
    )"""


def auditor_afirmacion_vigente(afirmacion: dict[str, Any]) -> bool:
    if int(afirmacion.get("es_historico") or 0) == 1:
        return False

    vigencia = str(afirmacion.get("vigencia") or "").strip().casefold()
    estado_vigencia = str(afirmacion.get("estado_vigencia") or "").strip().casefold()
    estados_vigentes = {"vigente", "vigente con evidencia"}

    if vigencia:
        return vigencia in estados_vigentes and (
            not estado_vigencia or estado_vigencia in estados_vigentes
        )
    return estado_vigencia in estados_vigentes


def auditor_clasificar_celda(
    aplicable: bool, afirmaciones: Sequence[dict[str, Any]]
) -> str:
    if not aplicable:
        return "No aplica"

    afirmaciones_vigentes = [
        afirmacion
        for afirmacion in afirmaciones
        if auditor_afirmacion_vigente(afirmacion)
        and afirmacion.get("estado_evidencia") not in {"Sin evidencia", "Descartado"}
    ]
    if not afirmaciones_vigentes:
        return "Sin evidencia"

    estados_completos = {
        "Confirmado por el cliente",
        "Corroborado por fuentes independientes",
    }
    if any(
        afirmacion.get("estado_evidencia") in estados_completos
        for afirmacion in afirmaciones_vigentes
    ):
        return "Con evidencia del cliente"

    estados_sugeridos = {"Sugerido por PREVERIX", "Pendiente o en conflicto"}
    if any(
        afirmacion.get("estado_evidencia") not in estados_sugeridos
        for afirmacion in afirmaciones_vigentes
    ):
        return "Evidencia parcial"
    return "Solo sugerida"


def auditor_es_vacio(estado: str) -> bool:
    return estado in {"Sin evidencia", "Solo sugerida", "Evidencia parcial"}


def auditor_frase_cierre(total_vacios: int) -> str | None:
    return AUDITOR_CIERRE_SIN_VACIOS if total_vacios == 0 else None


def auditor_motivo(estado: str) -> str:
    motivos = {
        "Sin evidencia": (
            "No hay afirmaciones vigentes asociadas a cargos de esta familia y nivel."
        ),
        "Solo sugerida": (
            "Las afirmaciones vigentes son sugerencias de PREVERIX o están "
            "pendientes o en conflicto."
        ),
        "Evidencia parcial": (
            "Hay afirmaciones vigentes, pero ninguna está confirmada por el cliente "
            "ni corroborada por fuentes independientes."
        ),
    }
    return motivos.get(
        estado, "La celda no tiene un vacío que requiera una tarea correctiva."
    )


def auditor_tarea_correctiva(familia: str, nivel: str) -> str:
    consultas_d0 = {
        ("Compras", "Jefatura/Superintendencia"): (
            'Consultar en español: "Minera Las Bambas" superintendencia compras '
            'abastecimiento; en inglés: "Las Bambas" procurement superintendent '
            "supply chain."
        ),
        ("Compras", "Profesional"): (
            'Consultar en español: "Minera Las Bambas" comprador senior materiales '
            'portal proveedores; en inglés: "Las Bambas" senior buyer materials '
            "supplier portal."
        ),
        ("Usuario técnico", "Jefatura/Superintendencia"): (
            'Consultar en español: "Minera Las Bambas" superintendencia mantenimiento '
            'planta concentradora; en inglés: "Las Bambas" plant maintenance '
            "superintendent concentrator."
        ),
    }
    consultas = {
        ("Compras", "Gerencia"): (
            "Revisar fuentes oficiales sobre políticas de categoría, habilitación y "
            "cadena de suministro."
        ),
        ("Contratos", "Gerencia"): (
            "Revisar fuentes oficiales sobre marcos contractuales y aprobaciones de "
            "proveedores."
        ),
        ("Contratos", "Jefatura/Superintendencia"): (
            "Consultar portales oficiales de licitaciones, contratos y homologación "
            "de proveedores."
        ),
        ("Contratos", "Profesional"): (
            "Revisar requisitos oficiales de evaluación de propuestas y registro de "
            "proveedores."
        ),
        ("Usuario técnico", "Gerencia"): (
            "Revisar fuentes oficiales de operaciones y mantenimiento; priorizar "
            "esta celda si aparece evidencia."
        ),
        ("Usuario técnico", "Profesional"): (
            "Buscar documentación técnica pública de planta sobre requerimientos de "
            "rejillas y tuberías."
        ),
    }
    return consultas_d0.get(
        (familia, nivel),
        consultas.get(
            (familia, nivel),
            "Revisar fuentes oficiales del cliente para esta familia funcional y nivel.",
        ),
    )


mcp = FastMCP("preverix_mcp")


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def resumen_expediente() -> dict[str, Any]:
    """Devuelve la organización principal, conteos del expediente y estados de cargos."""
    organizaciones = _execute_select(
        "SELECT id, nombre, alias_es, alias_en, tipo, pais, sector "
        "FROM organizacion ORDER BY id ASC LIMIT 1"
    )
    distribucion = _execute_select(
        "SELECT estado_evidencia, COUNT(*) AS total FROM cargo "
        "GROUP BY estado_evidencia ORDER BY estado_evidencia"
    )
    return {
        "organizacion_principal": organizaciones[0] if organizaciones else None,
        "conteos": {
            "cargos": _count_rows("cargo"),
            "personas": _count_rows("persona"),
            "vinculos": _count_rows("vinculo"),
            "fuentes": _count_rows("fuente"),
        },
        "distribucion_por_estado_evidencia": distribucion,
    }


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def buscar_cargos(
    familia_funcional: str = "",
    nivel: str = "",
    estado_evidencia: str = "",
    vigencia: str = "",
    solo_sin_titular: bool = False,
) -> list[dict[str, Any]]:
    """Busca cargos con filtros opcionales y sus titulares vinculados."""
    if not isinstance(solo_sin_titular, bool):
        raise TypeError("solo_sin_titular debe ser booleano.")
    familia = _clean_filter(familia_funcional, "familia_funcional")
    nivel = _clean_filter(nivel, "nivel")
    estado = _clean_filter(estado_evidencia, "estado_evidencia", 100)
    vigencia_normalizada = _vigencia_filter(vigencia)

    conditions: list[str] = []
    parameters: list[Any] = []
    if familia:
        conditions.append("c.familia_funcional = %s")
        parameters.append(familia)
    if nivel:
        conditions.append("c.nivel = %s")
        parameters.append(nivel)
    if estado:
        conditions.append("c.estado_evidencia = %s")
        parameters.append(estado)
    if vigencia_normalizada:
        conditions.append(f"{_cargo_vigencia_sql()} = %s")
        parameters.append(vigencia_normalizada)
    if solo_sin_titular:
        conditions.append(
            """NOT EXISTS (
                SELECT 1 FROM vinculo v_activo
                WHERE v_activo.cargo_id = c.id
                  AND (v_activo.fecha_inicio IS NULL
                       OR v_activo.fecha_inicio <= CURRENT_DATE)
                  AND (v_activo.fecha_fin IS NULL
                       OR v_activo.fecha_fin >= CURRENT_DATE)
            )"""
        )

    where_clause = f"WHERE {' AND '.join(conditions)}" if conditions else ""
    rows = _execute_select(
        f"""SELECT c.id, c.codigo,
                   COALESCE(c.codigo, CAST(c.id AS CHAR)) AS identificador,
                   c.es_simulado, c.organizacion_id,
                   c.titulo_original, c.idioma_titulo AS idioma,
                   c.titulo_traduccion AS traduccion_es,
                   c.familia_funcional, c.nivel, c.estado_evidencia,
                   c.estado_vigencia, {_cargo_vigencia_sql()} AS vigencia
            FROM cargo c
            {where_clause}
            ORDER BY c.id""",
        parameters,
    )
    if not rows:
        return []

    cargo_ids = [int(row["id"]) for row in rows]
    placeholders = ", ".join(["%s"] * len(cargo_ids))
    titular_rows = _execute_select(
        f"""SELECT v.cargo_id, p.identificador, v.tipo_autoridad,
                   v.fecha_inicio, v.fecha_fin,
                   CASE
                       WHEN (v.fecha_inicio IS NULL
                             OR v.fecha_inicio <= CURRENT_DATE)
                        AND (v.fecha_fin IS NULL
                             OR v.fecha_fin >= CURRENT_DATE)
                       THEN 1 ELSE 0
                   END AS activo
            FROM vinculo v
            INNER JOIN persona p ON p.id = v.persona_id
            WHERE v.cargo_id IN ({placeholders})
            ORDER BY v.cargo_id, p.identificador""",
        cargo_ids,
    )
    titulares: dict[int, list[dict[str, Any]]] = {}
    for holder in titular_rows:
        titulares.setdefault(int(holder["cargo_id"]), []).append(
            {
                "identificador": holder["identificador"],
                "tipo_autoridad": holder["tipo_autoridad"],
                "fecha_inicio": holder["fecha_inicio"],
                "fecha_fin": holder["fecha_fin"],
                "activo": bool(holder["activo"]),
            }
        )
    for row in rows:
        row["titulares"] = titulares.get(int(row["id"]), [])
    return rows


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def detalle_cargo(identificador_o_titulo: str) -> dict[str, Any]:
    """Devuelve ficha, titulares, afirmaciones trazables e información de auditoría disponible."""
    search = _clean_filter(identificador_o_titulo, "identificador_o_titulo", 500)
    if not search:
        raise ValueError("Indique un código o título de cargo.")

    cargos = _execute_select(
        """SELECT c.id, c.codigo, c.es_simulado, c.organizacion_id,
                  c.titulo_original, c.idioma_titulo, c.titulo_traduccion,
                  c.familia_funcional, c.nivel, c.estado_evidencia,
                  c.estado_vigencia, c.creado_en,
                  o.nombre AS organizacion_nombre
           FROM cargo c
           INNER JOIN organizacion o ON o.id = c.organizacion_id
           WHERE c.codigo = %s OR c.titulo_original = %s OR c.titulo_traduccion = %s
           ORDER BY CASE WHEN c.codigo = %s THEN 0
                         WHEN c.titulo_original = %s THEN 1 ELSE 2 END, c.id
           LIMIT 1""",
        (search, search, search, search, search),
    )
    if not cargos:
        return {"error": "No se encontró un cargo con ese identificador o título."}

    cargo = cargos[0]
    cargo_id = int(cargo["id"])
    titulares = _execute_select(
        """SELECT p.id AS persona_id, p.identificador, p.es_simulada,
                  p.titulo_original, p.idioma_titulo, p.traduccion_es,
                  v.tipo_autoridad, v.fecha_inicio, v.fecha_fin
           FROM vinculo v
           INNER JOIN persona p ON p.id = v.persona_id
           WHERE v.cargo_id = %s
           ORDER BY p.identificador""",
        (cargo_id,),
    )
    afirmaciones = _execute_select(
        """SELECT a.id, a.sujeto, a.atributo, a.valor, a.contenido,
                  a.estado_evidencia, a.estado_vigencia, a.vigencia,
                  a.es_sugerida_por_preverix, a.version, a.es_historico,
                  f.codigo AS fuente_codigo, f.origen AS tipo,
                  COALESCE(f.fecha_dato, f.fecha_del_dato) AS fecha_documento
           FROM afirmacion a
           INNER JOIN fuente f ON f.id = a.fuente_id
           WHERE a.cargo_id = %s AND a.estado_evidencia <> 'Descartado'
           ORDER BY a.id""",
        (cargo_id,),
    )
    auditoria_table = _execute_select(
        """SELECT COUNT(*) AS total
           FROM information_schema.tables
           WHERE table_schema = DATABASE() AND table_name = 'auditoria'"""
    )
    auditoria_disponible = bool(auditoria_table and int(auditoria_table[0]["total"]))

    sedes = [row["valor"] for row in afirmaciones if row["atributo"] == "sede"]
    funciones = [row for row in afirmaciones if row["atributo"] == "funcion"]
    return {
        "cargo": cargo,
        "titulares": titulares,
        "sede": sedes[0] if sedes else None,
        "sedes": sedes,
        "funciones": funciones,
        "afirmaciones": afirmaciones,
        "auditoria": {
            "disponible": auditoria_disponible,
            "registros": [],
            "nota": (
                "La tabla auditoria existe, pero no se consulta porque el esquema "
                "no define una relación de cargo verificable."
                if auditoria_disponible
                else "La tabla auditoria no existe en el esquema actual."
            ),
        },
    }


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def listar_personas(solo_sin_cargo: bool = False) -> list[dict[str, Any]]:
    """Lista personas, títulos declarados y cargos vinculados."""
    if not isinstance(solo_sin_cargo, bool):
        raise TypeError("solo_sin_cargo debe ser booleano.")
    no_cargo_clause = (
        "WHERE NOT EXISTS (SELECT 1 FROM vinculo v "
        "WHERE v.persona_id = p.id AND v.cargo_id IS NOT NULL)"
        if solo_sin_cargo
        else ""
    )
    personas = _execute_select(
        f"""SELECT p.id, p.identificador, p.es_simulada, p.fuente_oficial,
                   p.titulo_original, p.idioma_titulo, p.traduccion_es
            FROM persona p
            {no_cargo_clause}
            ORDER BY p.id"""
    )
    if not personas:
        return []

    persona_ids = [int(row["id"]) for row in personas]
    placeholders = ", ".join(["%s"] * len(persona_ids))
    cargo_rows = _execute_select(
        f"""SELECT v.persona_id, c.id AS cargo_id, c.codigo,
                   c.titulo_original, c.idioma_titulo, c.titulo_traduccion,
                   v.tipo_autoridad
            FROM vinculo v
            INNER JOIN cargo c ON c.id = v.cargo_id
            WHERE v.persona_id IN ({placeholders})
            ORDER BY v.persona_id, c.id""",
        persona_ids,
    )
    cargos_por_persona: dict[int, list[dict[str, Any]]] = {}
    for row in cargo_rows:
        cargos_por_persona.setdefault(int(row["persona_id"]), []).append(
            {
                "cargo_id": row["cargo_id"],
                "codigo": row["codigo"],
                "titulo_original": row["titulo_original"],
                "idioma_titulo": row["idioma_titulo"],
                "titulo_traduccion": row["titulo_traduccion"],
                "tipo_autoridad": row["tipo_autoridad"],
            }
        )
    for person in personas:
        person["cargos"] = cargos_por_persona.get(int(person["id"]), [])
    return personas


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def consultar_afirmaciones(
    estado_evidencia: str = "",
    vigencia: str = "",
    fuente_codigo: str = "",
) -> list[dict[str, Any]]:
    """Consulta afirmaciones no descartadas con su sujeto y fuente documental."""
    estado = _clean_filter(estado_evidencia, "estado_evidencia", 100)
    vigencia_normalizada = _vigencia_filter(vigencia)
    codigo_fuente = _clean_filter(fuente_codigo, "fuente_codigo", 50)

    conditions = ["a.estado_evidencia <> 'Descartado'"]
    parameters: list[Any] = []
    if estado:
        conditions.append("a.estado_evidencia = %s")
        parameters.append(estado)
    if vigencia_normalizada:
        conditions.append("a.vigencia = %s")
        parameters.append(vigencia_normalizada)
    if codigo_fuente:
        conditions.append("f.codigo = %s")
        parameters.append(codigo_fuente)

    return _execute_select(
        f"""SELECT a.id, a.sujeto, a.atributo, a.valor, a.contenido,
                   a.estado_evidencia, a.estado_vigencia, a.vigencia,
                   a.es_sugerida_por_preverix, a.version, a.es_historico,
                   CASE WHEN c.id IS NOT NULL THEN 'cargo'
                        WHEN p.id IS NOT NULL THEN 'persona'
                        ELSE 'sin_vinculo' END AS sujeto_tipo,
                   COALESCE(c.codigo, p.identificador, a.sujeto) AS sujeto_identificador,
                   c.titulo_original AS cargo_titulo_original,
                   c.idioma_titulo AS cargo_idioma_titulo,
                   c.titulo_traduccion AS cargo_traduccion_es,
                   p.titulo_original AS persona_titulo_original,
                   p.idioma_titulo AS persona_idioma_titulo,
                   p.traduccion_es AS persona_traduccion_es,
                   f.codigo AS fuente_codigo, f.origen AS tipo,
                   COALESCE(f.fecha_dato, f.fecha_del_dato) AS fecha_documento
            FROM afirmacion a
            LEFT JOIN cargo c ON c.id = a.cargo_id
            LEFT JOIN persona p ON p.id = a.persona_id
            INNER JOIN fuente f ON f.id = a.fuente_id
            WHERE {' AND '.join(conditions)}
            ORDER BY a.id""",
        parameters,
    )


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def ver_afirmaciones(codigo: str) -> dict[str, Any]:
    """Devuelve las afirmaciones y su trazabilidad para un cargo o una persona."""
    identifier = _clean_filter(codigo, "codigo", 100)
    if not identifier:
        raise ValueError("Indique el código de un cargo o identificador de persona.")

    rows = _execute_select(
        """SELECT a.id, a.sujeto,
                  CASE WHEN c.id IS NOT NULL THEN 'cargo' ELSE 'persona' END AS sujeto_tipo,
                  COALESCE(c.codigo, p.identificador) AS sujeto_identificador,
                  a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                  a.vigencia, f.codigo AS fuente_codigo, f.origen AS tipo_fuente,
                  COALESCE(f.fecha_dato, f.fecha_del_dato) AS fecha_documento,
                  f.fecha_consulta, a.creado_en AS fecha_registro
           FROM afirmacion a
           LEFT JOIN cargo c ON c.id = a.cargo_id
           LEFT JOIN persona p ON p.id = a.persona_id
           INNER JOIN fuente f ON f.id = a.fuente_id
           WHERE (c.codigo = %s OR p.identificador = %s)
             AND a.estado_evidencia <> 'Descartado'
           ORDER BY a.id""",
        (identifier, identifier),
    )
    return {"codigo": identifier, "afirmaciones": rows}


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def ver_vacios() -> dict[str, Any]:
    """Clasifica las nueve celdas de la matriz con las reglas del auditor PHP."""
    expedientes = _execute_select(
        "SELECT id, organizacion_id FROM expediente ORDER BY id DESC LIMIT 1"
    )
    if not expedientes:
        return {"ok": False, "error": "No hay un expediente activo."}
    expediente = expedientes[0]

    matrix_rows = _execute_select(
        """SELECT id, familia_funcional, nivel, prioridad
           FROM celda_matriz
           WHERE expediente_id = %s""",
        (expediente["id"],),
    )
    matrix_by_position = {
        f'{row["familia_funcional"]}|{row["nivel"]}': row for row in matrix_rows
    }

    record_rows = _execute_select(
        """SELECT c.id AS cargo_id, c.codigo, c.es_simulado, c.titulo_original,
                  c.familia_funcional, c.nivel,
                  a.id AS afirmacion_id, a.atributo, a.valor, a.contenido,
                  a.estado_evidencia, a.estado_vigencia, a.vigencia, a.es_historico
           FROM cargo c
           LEFT JOIN afirmacion a
             ON a.cargo_id = c.id AND a.es_historico = 0
           WHERE c.organizacion_id = %s
           ORDER BY c.familia_funcional, c.nivel, c.id, a.id""",
        (expediente["organizacion_id"],),
    )
    cargo_groups: dict[str, dict[int, dict[str, Any]]] = {}
    for row in record_rows:
        key = f'{row["familia_funcional"]}|{row["nivel"]}'
        cargo_id = int(row["cargo_id"])
        cargo = cargo_groups.setdefault(key, {}).setdefault(
            cargo_id,
            {
                "id": cargo_id,
                "codigo": row["codigo"],
                "es_simulado": bool(row["es_simulado"]),
                "titulo_original": row["titulo_original"],
                "afirmaciones": [],
            },
        )
        if row["afirmacion_id"] is not None:
            cargo["afirmaciones"].append(
                {
                    "id": int(row["afirmacion_id"]),
                    "atributo": row["atributo"],
                    "valor": row["valor"],
                    "contenido": row["contenido"],
                    "estado_evidencia": row["estado_evidencia"],
                    "estado_vigencia": row["estado_vigencia"],
                    "vigencia": row["vigencia"],
                    "es_historico": int(row["es_historico"]),
                }
            )

    cells: list[dict[str, Any]] = []
    for familia in FAMILIAS_FUNCIONALES:
        for nivel in NIVELES_CARGO:
            key = f"{familia}|{nivel}"
            matrix_cell = matrix_by_position.get(key, {})
            prioridad = str(matrix_cell.get("prioridad") or "")
            aplicable = prioridad.strip().casefold() not in {
                "no aplica",
                "no aplicable",
            }
            cargos = list(cargo_groups.get(key, {}).values())
            afirmaciones_vigentes = [
                afirmacion
                for cargo in cargos
                for afirmacion in cargo["afirmaciones"]
                if auditor_afirmacion_vigente(afirmacion)
            ]
            estado = auditor_clasificar_celda(aplicable, afirmaciones_vigentes)
            cells.append(
                {
                    "familia": familia,
                    "nivel": nivel,
                    "prioridad": prioridad or "Sin prioridad definida",
                    "aplicable": aplicable,
                    "estado": estado,
                    "total_cargos": len(cargos),
                    "total_afirmaciones": len(afirmaciones_vigentes),
                    "hay_cargos_simulados": any(
                        cargo["es_simulado"] for cargo in cargos
                    ),
                    "simulado": False,
                }
            )

    vacios = [cell for cell in cells if auditor_es_vacio(cell["estado"])]
    total_vacios = len(vacios)
    frase_cierre = auditor_frase_cierre(total_vacios)
    return {
        "ok": True,
        "total_celdas": len(cells),
        "total_aplicables": sum(1 for cell in cells if cell["aplicable"]),
        "total_vacios": total_vacios,
        "resumen": frase_cierre
        or f"Se detectaron {total_vacios} vacíos en las fuentes registradas.",
        "frase_cierre": frase_cierre,
        "simulado": False,
        "vacios": [
            {
                "celda": f'{cell["familia"]} · {cell["nivel"]}',
                "estado": cell["estado"],
                "motivo": auditor_motivo(cell["estado"]),
                "tarea_correctiva": auditor_tarea_correctiva(
                    cell["familia"], cell["nivel"]
                ),
            }
            for cell in vacios
        ],
        "celdas": cells,
    }


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def ver_expediente() -> dict[str, Any]:
    """Devuelve ficha del expediente activo y sus seis acciones R01 registradas."""
    expedientes = _execute_select(
        """SELECT e.id, o.nombre AS cliente, e.oferta,
                  e.ruta_activa AS ruta, e.objetivo
           FROM expediente e
           INNER JOIN organizacion o ON o.id = e.organizacion_id
           ORDER BY e.id DESC
           LIMIT 1"""
    )
    if not expedientes:
        return {"error": "No hay un expediente activo."}

    expediente = expedientes[0]
    acciones = _execute_select(
        """SELECT id, orden, descripcion, estado, responsable,
                  fecha_programada, canal
           FROM accion
           WHERE expediente_id = %s
           ORDER BY orden, id""",
        (expediente["id"],),
    )
    expediente["acciones_r01"] = acciones
    return expediente


def _validate_chat_sql(sql: str) -> str:
    if not isinstance(sql, str):
        raise TypeError("sql debe ser texto.")
    statement = sql.strip()
    if not statement or len(statement) > 16000:
        raise ValueError("sql debe contener una sentencia de hasta 16000 caracteres.")
    if ";" in statement or any(
        marker in statement for marker in ("--", "/*", "*/", "#")
    ):
        raise ValueError("Solo se permite una sentencia SQL sin comentarios.")

    _validate_select(statement)
    return statement


@mcp.tool(annotations=READ_ONLY_ANNOTATIONS)
def ejecutar_sql(sql: str) -> dict[str, Any]:
    """Ejecuta una consulta SELECT con la cuenta de solo lectura preverix_mcp."""
    try:
        statement = _validate_chat_sql(sql)
    except (TypeError, ValueError) as error:
        return {"ok": False, "error": str(error)}

    try:
        return {"ok": True, "filas": _execute_select(statement)}
    except pymysql.MySQLError as error:
        return {"ok": False, "error_mysql": str(error)}


async def _registered_tools() -> list[Any]:
    listing = mcp._tool_manager.list_tools()
    if inspect.isawaitable(listing):
        listing = await listing
    return list(listing)


def _strings_in(value: Any) -> list[str]:
    if isinstance(value, str):
        return [value]
    if isinstance(value, dict):
        return [text for item in value.values() for text in _strings_in(item)]
    if isinstance(value, (list, tuple)):
        return [text for item in value for text in _strings_in(item)]
    return []


async def _run_e5_tests() -> None:
    tools = await _registered_tools()
    expected_names = {
        "resumen_expediente",
        "buscar_cargos",
        "detalle_cargo",
        "listar_personas",
        "consultar_afirmaciones",
        "ver_afirmaciones",
        "ver_vacios",
        "ver_expediente",
        "ejecutar_sql",
    }
    names = {getattr(tool, "name", "") for tool in tools}
    if names != expected_names:
        raise AssertionError(f"Conjunto de herramientas MCP inesperado: {sorted(names)}")
    for tool in tools:
        name = getattr(tool, "name", "")
        annotations = getattr(tool, "annotations", None)
        if any(word in name.casefold() for word in WRITE_TOOL_WORDS):
            raise AssertionError(f"Nombre de herramienta con escritura: {name}")
        if not annotations or not getattr(annotations, "readOnlyHint", False):
            raise AssertionError(f"La herramienta {name} no anuncia solo lectura.")
        if getattr(annotations, "destructiveHint", True):
            raise AssertionError(f"La herramienta {name} anuncia comportamiento destructivo.")
    for statement in (
        "INSERT INTO persona (identificador) VALUES ('x')",
        "UPDATE persona SET identificador = 'x'",
        "DELETE FROM persona",
        "REPLACE INTO persona (identificador) VALUES ('x')",
        "TRUNCATE TABLE persona",
        "CREATE TABLE prueba (id INT)",
        "DROP TABLE persona",
        "SELECT * FROM persona INTO OUTFILE 'salida.txt'",
        "SELECT * FROM persona FOR UPDATE",
    ):
        try:
            _validate_select(statement)
        except ValueError:
            continue
        raise AssertionError("El validador permitió una sentencia de escritura.")
    print("PASS 1/6: herramientas MCP y sentencias SQL limitadas.")

    resumen = resumen_expediente()
    conteos = resumen["conteos"]
    if conteos["cargos"] != 13 or conteos["personas"] != 11:
        raise AssertionError(
            f"Conteos E5 esperados 13 cargos/11 personas; "
            f"obtenidos {conteos['cargos']}/{conteos['personas']}."
        )
    print("PASS 2/6: resumen con 13 cargos y 11 personas.")

    detalle = detalle_cargo("Comprador Sénior de Bienes")
    cargo = detalle.get("cargo", {})
    funciones = detalle.get("funciones", [])
    if cargo.get("titulo_original") != "Comprador Sénior de Bienes":
        raise AssertionError("No se encontró el cargo E5 solicitado.")
    if detalle.get("sede") != "Lima" or len(funciones) != 3:
        raise AssertionError("El cargo E5 no tiene sede Lima y tres funciones.")
    if detalle.get("titulares"):
        raise AssertionError("El cargo E5 debería estar sin titular.")
    if any(
        function.get("estado_evidencia") != "Reportado por tercero"
        or function.get("vigencia") != "vigente"
        for function in funciones
    ):
        raise AssertionError("Las tres funciones no tienen estado/vigencia esperados.")
    print("PASS 3/6: cargo vacante con sede Lima y tres funciones de tercero vigentes.")
    vacantes = buscar_cargos(solo_sin_titular=True)
    cargo_sin_titular = next(
        (
            row
            for row in vacantes
            if row["titulo_original"] == "Comprador Sénior de Bienes"
        ),
        None,
    )
    if cargo_sin_titular is None:
        raise AssertionError("buscar_cargos no devolvió el cargo E5 sin titular activo.")
    required_cargo_fields = {
        "identificador",
        "titulo_original",
        "idioma",
        "traduccion_es",
        "familia_funcional",
        "nivel",
        "estado_evidencia",
        "vigencia",
        "titulares",
    }
    if not required_cargo_fields.issubset(cargo_sin_titular):
        raise AssertionError("buscar_cargos no devuelve todos los campos requeridos.")

    personas_sin_cargo = listar_personas(solo_sin_cargo=True)
    demo_persona = next(
        (
            person
            for person in personas_sin_cargo
            if person["identificador"] == "DEMO-F-8-1b5035a7bf16f87a"
        ),
        None,
    )
    if (
        demo_persona is None
        or demo_persona.get("titulo_original") != "Senior Contracts Specialist"
        or not demo_persona.get("traduccion_es")
    ):
        raise AssertionError(
            "No se encontró el perfil DEMO-F-B sin cargo con título y traducción."
        )
    print("PASS 4/6: persona DEMO-F-B sin cargo con título original y traducción.")

    results = [
        resumen,
        buscar_cargos(),
        vacantes,
        detalle,
        listar_personas(),
        personas_sin_cargo,
        consultar_afirmaciones(),
    ]
    trace = ver_afirmaciones("DEMO-CRG-07")
    person_trace = ver_afirmaciones("DEMO-F-8-1b5035a7bf16f87a")
    audit = ver_vacios()
    case = ver_expediente()
    read_sql = ejecutar_sql("SELECT 1 AS prueba")
    results.extend([trace, person_trace, audit, case, read_sql])
    forbidden_name = "DEMO Pedro Falso Inventado".casefold()
    if any(forbidden_name in text.casefold() for text in _strings_in(results)):
        raise AssertionError("Una consulta devolvió registros de DEMO Pedro Falso Inventado.")
    print("PASS 5/6: ninguna herramienta de lectura devuelve la persona prohibida.")

    required_trace_fields = {
        "atributo",
        "valor",
        "estado_evidencia",
        "vigencia",
        "fuente_codigo",
        "tipo_fuente",
        "fecha_documento",
        "fecha_consulta",
        "fecha_registro",
    }
    if not trace["afirmaciones"] or not required_trace_fields.issubset(
        trace["afirmaciones"][0]
    ):
        raise AssertionError("ver_afirmaciones no devuelve la trazabilidad solicitada.")
    if not person_trace["afirmaciones"]:
        raise AssertionError("ver_afirmaciones no resolvió el identificador de persona.")
    if read_sql != {"ok": True, "filas": [{"prueba": 1}]}:
        raise AssertionError("ejecutar_sql no devolvió correctamente las filas de SELECT.")
    if audit.get("ok") is not True or audit.get("total_celdas") != 9:
        raise AssertionError("ver_vacios no devolvió la matriz completa de nueve celdas.")
    if audit["total_vacios"] != len(audit["vacios"]):
        raise AssertionError("ver_vacios devolvió un conteo de vacíos inconsistente.")
    if audit["total_vacios"] == 0:
        if audit["frase_cierre"] != AUDITOR_CIERRE_SIN_VACIOS:
            raise AssertionError("ver_vacios no devolvió la frase de cierre exacta.")
    elif audit["frase_cierre"] is not None:
        raise AssertionError("ver_vacios devolvió la frase de cierre con vacíos activos.")
    for gap in audit["vacios"]:
        if not {"celda", "estado", "motivo", "tarea_correctiva"}.issubset(gap):
            raise AssertionError("ver_vacios omitió datos obligatorios de un vacío.")
        if not gap["motivo"] or not gap["tarea_correctiva"]:
            raise AssertionError("ver_vacios devolvió un motivo o tarea vacíos.")
    if not {"cliente", "oferta", "ruta", "objetivo", "acciones_r01"}.issubset(case):
        raise AssertionError("ver_expediente omitió datos de la ficha del caso.")
    if len(case["acciones_r01"]) != 6:
        raise AssertionError("ver_expediente no devolvió las seis acciones R01.")
    if any("estado" not in action for action in case["acciones_r01"]):
        raise AssertionError("ver_expediente omitió el estado actual de una acción R01.")

    denied_insert = ejecutar_sql(
        "INSERT INTO cargo (identificador, titulo_original, idioma_titulo) "
        "VALUES ('DEMO-TEST', 'Prueba', 'es')"
    )
    if denied_insert != {"ok": False, "error": "Solo se permiten sentencias SELECT."}:
        raise AssertionError(
            "El servidor no rechazó el INSERT antes de enviarlo a MySQL."
        )
    print(
        "PASS 6/6: auditoría, expediente R01, ver_afirmaciones trazable y "
        "DML rechazado localmente."
    )
    print("Prueba E5 completada: 6/6 verificaciones aprobadas.")


def main() -> None:
    parser = argparse.ArgumentParser(description="Servidor MCP de solo lectura de PREVERIX.")
    parser.add_argument("--test", action="store_true", help="Ejecuta la Prueba E5 local.")
    args = parser.parse_args()
    if args.test:
        asyncio.run(_run_e5_tests())
        return
    mcp.run(transport="stdio")


if __name__ == "__main__":
    main()
