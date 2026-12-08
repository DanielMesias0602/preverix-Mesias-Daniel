import asyncio
import sys
import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "mcp"))

import servidor


class AuditorTests(unittest.TestCase):
    def test_clasifica_las_cinco_categorias_con_las_reglas_php(self):
        clasificar = servidor.auditor_clasificar_celda
        afirmacion = {
            "estado_evidencia": "Sugerido por PREVERIX",
            "vigencia": "vigente",
            "estado_vigencia": "Vigente",
            "es_historico": 0,
        }

        self.assertEqual(clasificar(False, [afirmacion]), "No aplica")
        self.assertEqual(clasificar(True, []), "Sin evidencia")
        self.assertEqual(clasificar(True, [afirmacion]), "Solo sugerida")
        self.assertEqual(
            clasificar(
                True,
                [{**afirmacion, "estado_evidencia": "Reportado por tercero"}],
            ),
            "Evidencia parcial",
        )
        self.assertEqual(
            clasificar(
                True,
                [
                    {
                        **afirmacion,
                        "estado_evidencia": "Corroborado por fuentes independientes",
                    }
                ],
            ),
            "Con evidencia del cliente",
        )

    def test_excluye_afirmaciones_historicas_o_no_vigentes(self):
        clasificar = servidor.auditor_clasificar_celda
        self.assertEqual(
            clasificar(
                True,
                [
                    {
                        "estado_evidencia": "Confirmado por el cliente",
                        "vigencia": "vigente",
                        "estado_vigencia": "Vencido",
                        "es_historico": 0,
                    }
                ],
            ),
            "Sin evidencia",
        )

    def test_cierre_y_consulta_d0_se_mantienen_exactos(self):
        self.assertEqual(
            servidor.auditor_frase_cierre(0),
            "Sin vacíos detectados en las fuentes registradas; "
            "esto no prueba que no existan otros cargos",
        )
        self.assertIsNone(servidor.auditor_frase_cierre(1))
        self.assertEqual(
            servidor.auditor_tarea_correctiva(
                "Compras", "Jefatura/Superintendencia"
            ),
            'Consultar en español: "Minera Las Bambas" superintendencia compras '
            'abastecimiento; en inglés: "Las Bambas" procurement superintendent '
            "supply chain.",
        )


class ReadOnlyMcpTests(unittest.TestCase):
    def test_sql_interactivo_rechaza_toda_sentencia_que_no_sea_select(self):
        for statement in (
            "INSERT INTO persona (identificador) VALUES ('x')",
            "UPDATE persona SET identificador = 'x'",
            "DELETE FROM persona",
            "DROP TABLE persona",
        ):
            with self.subTest(statement=statement):
                with self.assertRaises(ValueError):
                    servidor._validate_chat_sql(statement)

    def test_registra_herramientas_de_auditoria_y_expediente(self):
        tools = asyncio.run(servidor._registered_tools())
        names = {tool.name for tool in tools}
        self.assertIn("ver_vacios", names)
        self.assertIn("ver_expediente", names)


if __name__ == "__main__":
    unittest.main()
