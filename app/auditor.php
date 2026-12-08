<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

const AUDITOR_CIERRE_SIN_VACIOS = 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos';

function auditorAfirmacionVigente(array $afirmacion): bool
{
    if ((int) ($afirmacion['es_historico'] ?? 0) === 1) {
        return false;
    }

    $vigencia = strtolower(trim((string) ($afirmacion['vigencia'] ?? '')));

    if ($vigencia !== '') {
        $estadoVigencia = strtolower(trim((string) ($afirmacion['estado_vigencia'] ?? '')));

        return in_array($vigencia, ['vigente', 'vigente con evidencia'], true)
            && (
                $estadoVigencia === ''
                || in_array($estadoVigencia, ['vigente', 'vigente con evidencia'], true)
            );
    }

    return in_array(
        strtolower(trim((string) ($afirmacion['estado_vigencia'] ?? ''))),
        ['vigente', 'vigente con evidencia'],
        true,
    );
}

function auditorClasificarCelda(bool $aplicable, array $afirmaciones): string
{
    if (!$aplicable) {
        return 'No aplica';
    }

    $afirmacionesVigentes = array_values(array_filter(
        $afirmaciones,
        static fn (array $afirmacion): bool => auditorAfirmacionVigente($afirmacion)
            && !in_array(
                (string) ($afirmacion['estado_evidencia'] ?? ''),
                ['Sin evidencia', 'Descartado'],
                true,
            ),
    ));

    if ($afirmacionesVigentes === []) {
        return 'Sin evidencia';
    }

    foreach ($afirmacionesVigentes as $afirmacion) {
        if (in_array(
            (string) ($afirmacion['estado_evidencia'] ?? ''),
            ['Confirmado por el cliente', 'Corroborado por fuentes independientes'],
            true,
        )) {
            return 'Con evidencia del cliente';
        }
    }

    foreach ($afirmacionesVigentes as $afirmacion) {
        if (!in_array(
            (string) ($afirmacion['estado_evidencia'] ?? ''),
            ['Sugerido por PREVERIX', 'Pendiente o en conflicto'],
            true,
        )) {
            return 'Evidencia parcial';
        }
    }

    return 'Solo sugerida';
}

function auditorEsVacio(string $estado): bool
{
    return in_array($estado, ['Sin evidencia', 'Solo sugerida', 'Evidencia parcial'], true);
}

function auditorFraseCierre(int $totalVacios): ?string
{
    return $totalVacios === 0 ? AUDITOR_CIERRE_SIN_VACIOS : null;
}

function auditorSimulacionCompletaSolicitada(array $parametros): bool
{
    $simularCompleto = $parametros['simular_completo'] ?? null;
    $simularTodo = $parametros['simular_todo'] ?? null;

    return (is_string($simularCompleto) && $simularCompleto === '1')
        || (is_string($simularTodo) && $simularTodo === '1');
}

function auditorEstadoClaseCss(string $estado): string
{
    return match ($estado) {
        'No aplica' => 'is-no-aplica',
        'Sin evidencia' => 'is-sin-evidencia',
        'Solo sugerida' => 'is-solo-sugerida',
        'Evidencia parcial' => 'is-parcial',
        'Con evidencia del cliente' => 'is-con-evidencia',
        default => '',
    };
}

function auditorMotivo(string $estado): string
{
    return match ($estado) {
        'Sin evidencia' => 'No hay afirmaciones vigentes asociadas a cargos de esta familia y nivel.',
        'Solo sugerida' => 'Las afirmaciones vigentes son sugerencias de PREVERIX o están pendientes o en conflicto.',
        'Evidencia parcial' => 'Hay afirmaciones vigentes, pero ninguna está confirmada por el cliente ni corroborada por fuentes independientes.',
        default => 'La celda no tiene un vacío que requiera una tarea correctiva.',
    };
}

function auditorTareaCorrectiva(string $familia, string $nivel): string
{
    $consultasD0 = [
        'Compras|Jefatura/Superintendencia' => 'Consultar en español: "Minera Las Bambas" superintendencia compras abastecimiento; en inglés: "Las Bambas" procurement superintendent supply chain.',
        'Compras|Profesional' => 'Consultar en español: "Minera Las Bambas" comprador senior materiales portal proveedores; en inglés: "Las Bambas" senior buyer materials supplier portal.',
        'Usuario técnico|Jefatura/Superintendencia' => 'Consultar en español: "Minera Las Bambas" superintendencia mantenimiento planta concentradora; en inglés: "Las Bambas" plant maintenance superintendent concentrator.',
    ];

    $consultas = [
        'Compras|Gerencia' => 'Revisar fuentes oficiales sobre políticas de categoría, habilitación y cadena de suministro.',
        'Contratos|Gerencia' => 'Revisar fuentes oficiales sobre marcos contractuales y aprobaciones de proveedores.',
        'Contratos|Jefatura/Superintendencia' => 'Consultar portales oficiales de licitaciones, contratos y homologación de proveedores.',
        'Contratos|Profesional' => 'Revisar requisitos oficiales de evaluación de propuestas y registro de proveedores.',
        'Usuario técnico|Gerencia' => 'Revisar fuentes oficiales de operaciones y mantenimiento; priorizar esta celda si aparece evidencia.',
        'Usuario técnico|Profesional' => 'Buscar documentación técnica pública de planta sobre requerimientos de rejillas y tuberías.',
    ];
    $key = $familia . '|' . $nivel;

    return $consultasD0[$key] ?? $consultas[$key] ?? 'Revisar fuentes oficiales del cliente para esta familia funcional y nivel.';
}

function auditorObtenerResultado(PDO $pdo, array $expediente, bool $simularTodo = false): array
{
    $matrixStatement = $pdo->prepare(
        'SELECT id, familia_funcional, nivel, prioridad
         FROM celda_matriz
         WHERE expediente_id = :expediente_id',
    );
    $matrixStatement->execute(['expediente_id' => $expediente['id']]);
    $matrixByPosition = [];

    foreach ($matrixStatement->fetchAll() as $matrixCell) {
        $matrixByPosition[$matrixCell['familia_funcional'] . '|' . $matrixCell['nivel']] = $matrixCell;
    }

    $recordsStatement = $pdo->prepare(
        'SELECT c.id AS cargo_id, c.codigo, c.es_simulado, c.titulo_original,
                c.familia_funcional, c.nivel,
                a.id AS afirmacion_id, a.atributo, a.valor, a.contenido,
                a.estado_evidencia, a.estado_vigencia, a.vigencia, a.es_historico,
                f.origen, f.fecha_consulta, f.fecha_del_dato
         FROM cargo c
         LEFT JOIN afirmacion a ON a.cargo_id = c.id AND a.es_historico = 0
         LEFT JOIN fuente f ON f.id = a.fuente_id
         WHERE c.organizacion_id = :organizacion_id
         ORDER BY c.familia_funcional, c.nivel, c.id, a.id',
    );
    $recordsStatement->execute(['organizacion_id' => $expediente['organizacion_id']]);
    $cargoGroups = [];

    foreach ($recordsStatement->fetchAll() as $row) {
        $key = $row['familia_funcional'] . '|' . $row['nivel'];
        $cargoId = (int) $row['cargo_id'];
        $cargoGroups[$key][$cargoId] ??= [
            'id' => $cargoId,
            'codigo' => $row['codigo'],
            'es_simulado' => (int) $row['es_simulado'] === 1,
            'titulo_original' => $row['titulo_original'],
            'afirmaciones' => [],
        ];

        if ($row['afirmacion_id'] !== null) {
            $cargoGroups[$key][$cargoId]['afirmaciones'][] = [
                'id' => (int) $row['afirmacion_id'],
                'atributo' => $row['atributo'],
                'valor' => $row['valor'],
                'contenido' => $row['contenido'],
                'estado_evidencia' => $row['estado_evidencia'],
                'estado_vigencia' => $row['estado_vigencia'],
                'vigencia' => $row['vigencia'],
                'es_historico' => (int) $row['es_historico'],
                'origen' => $row['origen'],
                'fecha_consulta' => $row['fecha_consulta'],
                'fecha_del_dato' => $row['fecha_del_dato'],
            ];
        }
    }

    $cells = [];

    foreach (FAMILIAS_FUNCIONALES as $familia) {
        foreach (NIVELES_CARGO as $nivel) {
            $key = $familia . '|' . $nivel;
            $matrixCell = $matrixByPosition[$key] ?? [];
            $prioridad = (string) ($matrixCell['prioridad'] ?? '');
            $aplicable = !in_array(strtolower(trim($prioridad)), ['no aplica', 'no aplicable'], true);
            $cargos = array_values($cargoGroups[$key] ?? []);
            $afirmacionesVigentes = [];

            foreach ($cargos as $cargo) {
                foreach ($cargo['afirmaciones'] as $afirmacion) {
                    if (auditorAfirmacionVigente($afirmacion)) {
                        $afirmacionesVigentes[] = $afirmacion;
                    }
                }
            }

            $estado = auditorClasificarCelda($aplicable, $afirmacionesVigentes);
            $simulado = $simularTodo && $aplicable;

            if ($simulado) {
                $estado = 'Con evidencia del cliente';
            }

            $cells[] = [
                'id' => isset($matrixCell['id']) ? (int) $matrixCell['id'] : null,
                'familia' => $familia,
                'nivel' => $nivel,
                'prioridad' => $prioridad !== '' ? $prioridad : 'Sin prioridad definida',
                'aplicable' => $aplicable,
                'estado' => $estado,
                'motivo' => auditorMotivo($estado),
                'tarea_correctiva' => auditorEsVacio($estado) ? auditorTareaCorrectiva($familia, $nivel) : null,
                'total_cargos' => count($cargos),
                'total_afirmaciones' => count($afirmacionesVigentes),
                'hay_cargos_simulados' => count(array_filter(
                    $cargos,
                    static fn (array $cargo): bool => $cargo['es_simulado'],
                )) > 0,
                'cargos' => $cargos,
                'simulado' => $simulado,
            ];
        }
    }

    $vacios = array_values(array_filter(
        $cells,
        static fn (array $cell): bool => auditorEsVacio($cell['estado']),
    ));
    $totalVacios = count($vacios);

    return [
        'celdas' => $cells,
        'vacios' => $vacios,
        'total_vacios' => $totalVacios,
        'total_aplicables' => count(array_filter(
            $cells,
            static fn (array $cell): bool => $cell['aplicable'],
        )),
        'frase_cierre' => auditorFraseCierre($totalVacios),
        'simulado' => $simularTodo,
    ];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    startApp();

    $pageTitle = 'Auditor';
    $activePage = 'auditor';
    $errorMessage = null;
    $expedition = null;
    $audit = null;
    $simulation = auditorSimulacionCompletaSolicitada($_GET);
    $reports = [];
    $pdo = null;

    try {
        $pdo = getPDO();
        $expedition = getActiveExpedition($pdo);

        if ($expedition !== null) {
            $audit = auditorObtenerResultado($pdo, $expedition, $simulation);
            $reportsStatement = $pdo->prepare(
                'SELECT id, resumen, total_vacios, creado_en
                 FROM informe_auditoria
                 ORDER BY creado_en DESC, id DESC',
            );
            $reportsStatement->execute();
            $reports = $reportsStatement->fetchAll();
        }
    } catch (PDOException $exception) {
        error_log('PREVERIX auditor page failed: ' . $exception->getCode());
        $errorMessage = 'No se pudo consultar la auditoría. Verifica la conexión y el esquema de MySQL.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }

    require __DIR__ . '/header.php';
    ?>

    <?php if ($errorMessage !== null): ?>
        <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
    <?php elseif ($expedition === null): ?>
        <div class="panel empty-state">No hay un expediente activo que auditar.</div>
    <?php elseif ($audit !== null): ?>
        <section class="section">
            <div class="section-header">
                <div>
                    <h2>Resumen de vacíos</h2>
                    <p>La clasificación usa afirmaciones vigentes asociadas a cargos de cada familia y nivel; no emplea IA.</p>
                </div>
                <div class="map-actions">
                    <a class="button secondary" href="<?= h($simulation ? 'mapa.php?simular_completo=1' : 'mapa.php') ?>">Abrir mapa 3×3</a>
                    <?php if ($simulation): ?>
                        <a class="button secondary" href="auditor.php">Volver a auditoría real</a>
                    <?php else: ?>
                        <a class="button secondary" href="auditor.php?simular_completo=1">Simular cobertura completa</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="notice <?= $audit['total_vacios'] === 0 ? 'notice-success' : 'notice-warning' ?>">
                <?php if ($audit['frase_cierre'] !== null): ?>
                    <?= h($audit['frase_cierre']) ?>
                <?php else: ?>
                    <?= h($audit['total_vacios']) ?> vacíos detectados en las fuentes registradas.
                <?php endif; ?>
            </div>
            <?php if ($simulation): ?>
                <p class="muted small">Cobertura simulada en memoria; la base de datos no fue modificada.</p>
            <?php endif; ?>
            <?php if ($audit['vacios'] !== []): ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th scope="col">Celda</th>
                            <th scope="col">Estado</th>
                            <th scope="col">Motivo</th>
                            <th scope="col">Tarea correctiva</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($audit['vacios'] as $cell): ?>
                            <tr>
                                <td><?= h($cell['familia']) ?> · <?= h($cell['nivel']) ?></td>
                                <td><?= h($cell['estado']) ?></td>
                                <td><?= h($cell['motivo']) ?></td>
                                <td><?= h($cell['tarea_correctiva']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="panel empty-state">No hay tareas correctivas pendientes para las celdas aplicables.</div>
            <?php endif; ?>
        </section>

        <section class="section">
            <div class="section-header">
                <div>
                    <h2>Informes recibidos desde n8n</h2>
                    <p>Resúmenes guardados por el endpoint de informes.</p>
                </div>
            </div>
            <?php if ($reports === []): ?>
                <div class="panel empty-state">Todavía no se han recibido informes.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Vacíos</th>
                            <th scope="col">Resumen</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($reports as $report): ?>
                            <tr>
                                <td><?= h($report['creado_en']) ?></td>
                                <td><?= h($report['total_vacios']) ?></td>
                                <td><?= h($report['resumen']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php
    require __DIR__ . '/footer.php';
}