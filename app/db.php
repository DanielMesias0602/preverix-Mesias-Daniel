<?php

declare(strict_types=1);

const ESTADOS_EVIDENCIA = [
    'Corroborado por fuentes independientes',
    'Confirmado por fuente oficial',
    'Confirmado por el cliente',
    'Declarado por el profesional',
    'Reportado por tercero',
    'Pendiente o en conflicto',
    'Sugerido por PREVERIX',
    'Sin evidencia',
    'Descartado',
];

const ESTADOS_EVIDENCIA_CARGO = [
    'Corroborado por fuentes independientes',
    'Confirmado por fuente oficial',
    'Reportado por tercero',
    'Pendiente o en conflicto',
    'Sugerido por PREVERIX',
    'Sin evidencia',
    'Descartado',
];

const ESTADOS_VIGENCIA = [
    'Vigente',
    'Vigencia pendiente',
    'Vencido',
];

const ORIGENES_FUENTE = [
    'oficial_cliente',
    'declaracion_profesional',
    'tercero',
    'simulada',
    'oficial_empresa',
    'reporte_corporativo',
];

const FAMILIAS_FUNCIONALES = [
    'Compras',
    'Contratos',
    'Usuario técnico',
];

const NIVELES_CARGO = [
    'Gerencia',
    'Jefatura/Superintendencia',
    'Profesional',
];

class ValidationException extends RuntimeException
{
}

class ConflictException extends RuntimeException
{
}

function getPDO(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configPath = __DIR__ . '/config.php';

    if (!is_file($configPath)) {
        throw new RuntimeException('Falta app/config.php. Copia config.example.php y configura MySQL local.');
    }

    $config = require $configPath;
    $requiredKeys = ['host', 'port', 'dbname', 'user', 'password', 'charset'];

    if (!is_array($config) || array_diff($requiredKeys, array_keys($config)) !== []) {
        throw new RuntimeException('La configuración de MySQL está incompleta.');
    }

    if (
        !is_string($config['host'])
        || !is_string($config['dbname'])
        || !is_string($config['user'])
        || !is_string($config['password'])
        || $config['charset'] !== 'utf8mb4'
        || filter_var($config['port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false
    ) {
        throw new RuntimeException('La configuración de MySQL tiene valores inválidos.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        (int) $config['port'],
        $config['dbname'],
    );

    $pdo = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function validateDemoIdentifier(string $identifier): void
{
    if (!str_starts_with($identifier, 'DEMO-')) {
        throw new InvalidArgumentException('El identificador simulado debe comenzar con DEMO-.');
    }

    if (containsContactPattern($identifier)) {
        throw new InvalidArgumentException('No se permiten correos ni teléfonos en identificadores simulados.');
    }
}

function containsContactPattern(string $value): bool
{
    if (str_contains($value, '@')) {
        return true;
    }

    return preg_match(
        '/(?<!\d)(?:\+?51[\s.-]?)?9\d{8}(?!\d)|(?<!\d)\+?\d{1,3}[\s.-]?\(?\d{2,3}\)?[\s.-]\d{3}[\s.-]\d{3,4}(?!\d)/',
        $value,
    ) === 1;
}

function assertNoContactPatterns(array $values): void
{
    foreach ($values as $value) {
        if (is_string($value) && containsContactPattern($value)) {
            throw new InvalidArgumentException('No se permiten correos ni teléfonos personales en estos datos.');
        }
    }
}

function logRejectedAttempt(PDO $pdo, string $table, array $payload, string $reason): void
{
    $safePayload = json_encode(
        ['campos_recibidos' => array_values(array_map('strval', array_keys($payload)))],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    );

    $statement = $pdo->prepare(
        'INSERT INTO bitacora_rechazo (tabla_destino, payload_rechazado, motivo)
         VALUES (:tabla_destino, :payload_rechazado, :motivo)',
    );
    $statement->execute([
        'tabla_destino' => $table,
        'payload_rechazado' => $safePayload,
        'motivo' => $reason,
    ]);
}

function rejectAttempt(PDO $pdo, string $table, array $payload, string $reason): void
{
    logRejectedAttempt($pdo, $table, $payload, $reason);
    throw new ValidationException($reason);
}

function validateDemoInput(PDO $pdo, string $table, string $identifier, array $payload): void
{
    try {
        validateDemoIdentifier($identifier);
        assertNoContactPatterns($payload);
    } catch (InvalidArgumentException $exception) {
        logRejectedAttempt($pdo, $table, $payload, $exception->getMessage());
        throw new ValidationException($exception->getMessage());
    }
}

function positiveId(PDO $pdo, string $table, mixed $value, array $payload): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($id === false) {
        rejectAttempt($pdo, $table, $payload, 'El identificador relacionado es obligatorio y debe ser válido.');
    }

    return (int) $id;
}

function requireExistingRecord(PDO $pdo, string $table, string $column, int $id, array $payload): void
{
    $allowedReferences = [
        'fuente' => 'fuente_id',
        'cargo' => 'cargo_id',
        'persona' => 'persona_id',
        'organizacion' => 'organizacion_id',
    ];

    if (!isset($allowedReferences[$table]) || $allowedReferences[$table] !== $column) {
        throw new LogicException('Referencia interna no permitida.');
    }

    $statement = $pdo->prepare(sprintf('SELECT id FROM %s WHERE id = :id', $table));
    $statement->execute(['id' => $id]);

    if ($statement->fetchColumn() === false) {
        rejectAttempt($pdo, 'afirmacion', $payload, 'La referencia seleccionada ya no existe.');
    }
}

function parseDateTimeInput(PDO $pdo, string $value, string $table, array $payload): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value)
        ?: DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);

    if (!$date || $date->format('Y-m-d') !== substr($value, 0, 10)) {
        rejectAttempt($pdo, $table, $payload, 'La fecha de consulta no tiene un formato válido.');
    }

    return $date->format('Y-m-d H:i:s');
}

function parseOptionalDate(PDO $pdo, mixed $value, string $table, array $payload): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        rejectAttempt($pdo, $table, $payload, 'La fecha del dato no tiene un formato válido.');
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    if (!$date || $date->format('Y-m-d') !== $value) {
        rejectAttempt($pdo, $table, $payload, 'La fecha del dato no es válida.');
    }

    return $date->format('Y-m-d');
}

function createSource(PDO $pdo, array $data): int
{
    $origin = $data['origen'] ?? '';
    $document = trim((string) ($data['enlace_o_documento'] ?? ''));
    $identifier = trim((string) ($data['codigo'] ?? ''));
    $payload = $data;

    if (!in_array($origin, ORIGENES_FUENTE, true) || $document === '') {
        rejectAttempt($pdo, 'fuente', $payload, 'Indica un origen válido y el enlace o nombre del documento.');
    }

    $code = null;

    if ($origin === 'simulada') {
        validateDemoInput($pdo, 'fuente', $identifier, $data);
        $code = $identifier;
    } elseif (containsContactPattern($document)) {
        rejectAttempt($pdo, 'fuente', $payload, 'No se permiten datos de correo o teléfono en el documento registrado.');
    }

    $consultedAt = parseDateTimeInput(
        $pdo,
        (string) ($data['fecha_consulta'] ?? ''),
        'fuente',
        $payload,
    );
    $dataDate = parseOptionalDate($pdo, $data['fecha_del_dato'] ?? null, 'fuente', $payload);

    $statement = $pdo->prepare(
        'INSERT INTO fuente (codigo, enlace_o_documento, origen, fecha_consulta, fecha_del_dato)
         VALUES (:codigo, :documento, :origen, :fecha_consulta, :fecha_del_dato)',
    );
    $statement->execute([
        'codigo' => $code,
        'documento' => $document,
        'origen' => $origin,
        'fecha_consulta' => $consultedAt,
        'fecha_del_dato' => $dataDate,
    ]);

    return (int) $pdo->lastInsertId();
}

function createSimulatedCargo(PDO $pdo, array $data): int
{
    $code = trim((string) ($data['codigo'] ?? ''));
    $payload = $data;
    validateDemoInput($pdo, 'cargo', $code, $data);

    $organizationId = positiveId($pdo, 'cargo', $data['organizacion_id'] ?? null, $payload);
    requireExistingOrganization($pdo, $organizationId, $payload);

    $title = trim((string) ($data['titulo_original'] ?? ''));
    $language = trim((string) ($data['idioma_titulo'] ?? ''));
    $family = trim((string) ($data['familia_funcional'] ?? ''));
    $level = trim((string) ($data['nivel'] ?? ''));
    $evidence = (string) ($data['estado_evidencia'] ?? '');
    $validity = (string) ($data['estado_vigencia'] ?? '');
    $translation = trim((string) ($data['titulo_traduccion'] ?? ''));
    assertNoContactPatterns([$title, $language, $translation, $family, $level]);

    if (
        $title === ''
        || strlen($title) > 500
        || $language === ''
        || strlen($language) > 20
        || !in_array($family, FAMILIAS_FUNCIONALES, true)
        || !in_array($level, NIVELES_CARGO, true)
        || !in_array($evidence, ESTADOS_EVIDENCIA_CARGO, true)
        || !in_array($validity, ESTADOS_VIGENCIA, true)
    ) {
        rejectAttempt($pdo, 'cargo', $payload, 'Completa el cargo con valores válidos.');
    }

    $statement = $pdo->prepare(
        'INSERT INTO cargo (
            codigo, es_simulado, organizacion_id, titulo_original, idioma_titulo,
            titulo_traduccion, familia_funcional, nivel, estado_evidencia, estado_vigencia
         ) VALUES (
            :codigo, 1, :organizacion_id, :titulo_original, :idioma_titulo,
            :titulo_traduccion, :familia_funcional, :nivel, :estado_evidencia, :estado_vigencia
         )',
    );
    $statement->execute([
        'codigo' => $code,
        'organizacion_id' => $organizationId,
        'titulo_original' => $title,
        'idioma_titulo' => $language,
        'titulo_traduccion' => $translation !== '' ? $translation : null,
        'familia_funcional' => $family,
        'nivel' => $level,
        'estado_evidencia' => $evidence,
        'estado_vigencia' => $validity,
    ]);

    return (int) $pdo->lastInsertId();
}

function requireExistingOrganization(PDO $pdo, int $organizationId, array $payload): void
{
    $statement = $pdo->prepare('SELECT id FROM organizacion WHERE id = :id');
    $statement->execute(['id' => $organizationId]);

    if ($statement->fetchColumn() === false) {
        rejectAttempt($pdo, 'cargo', $payload, 'La organización seleccionada no existe.');
    }
}

function createSimulatedPerson(PDO $pdo, array $data): int
{
    $identifier = trim((string) ($data['identificador'] ?? ''));
    validateDemoInput($pdo, 'persona', $identifier, $data);

    $statement = $pdo->prepare(
        'INSERT INTO persona (identificador, es_simulada, fuente_oficial)
         VALUES (:identificador, 1, 0)',
    );
    $statement->execute(['identificador' => $identifier]);

    return (int) $pdo->lastInsertId();
}

function createPersonCargoLink(PDO $pdo, array $data): int
{
    $payload = $data;
    $personId = positiveId($pdo, 'vinculo', $data['persona_id'] ?? null, $payload);
    $rawCargoId = $data['cargo_id'] ?? null;
    $cargoId = null;

    if ($rawCargoId !== null && $rawCargoId !== '') {
        $cargoId = positiveId($pdo, 'vinculo', $rawCargoId, $payload);
    }

    $authority = (string) ($data['tipo_autoridad'] ?? '');
    $authorities = ['decisor', 'influenciador', 'usuario_tecnico', 'gatekeeper', 'evaluador_comercial'];

    if (!in_array($authority, $authorities, true)) {
        rejectAttempt($pdo, 'vinculo', $payload, 'Selecciona un tipo de autoridad válido.');
    }

    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM persona WHERE id = :id AND es_simulada = 1 AND identificador LIKE :prefijo',
    );
    $statement->execute(['id' => $personId, 'prefijo' => 'DEMO-%']);

    if ((int) $statement->fetchColumn() !== 1) {
        rejectAttempt($pdo, 'vinculo', $payload, 'Solo se pueden vincular personas simuladas DEMO-.');
    }

    if ($cargoId !== null) {
        $statement = $pdo->prepare('SELECT id FROM cargo WHERE id = :id');
        $statement->execute(['id' => $cargoId]);

        if ($statement->fetchColumn() === false) {
            rejectAttempt($pdo, 'vinculo', $payload, 'El cargo seleccionado no existe.');
        }
    }

    $statement = $pdo->prepare(
        'INSERT INTO vinculo (persona_id, cargo_id, tipo_autoridad, fecha_inicio)
         VALUES (:persona_id, :cargo_id, :tipo_autoridad, CURRENT_DATE)',
    );
    $statement->execute([
        'persona_id' => $personId,
        'cargo_id' => $cargoId,
        'tipo_autoridad' => $authority,
    ]);

    return (int) $pdo->lastInsertId();
}

function normalizeAffirmation(PDO $pdo, array $data): array
{
    $payload = $data;
    $sourceId = positiveId($pdo, 'afirmacion', $data['fuente_id'] ?? null, $payload);
    $sourceStatement = $pdo->prepare(
        'SELECT id, fecha_del_dato FROM fuente WHERE id = :id',
    );
    $sourceStatement->execute(['id' => $sourceId]);
    $source = $sourceStatement->fetch();

    if (!$source) {
        rejectAttempt($pdo, 'afirmacion', $payload, 'La fuente seleccionada no existe; no se guardó la afirmación.');
    }

    $subject = trim((string) ($data['sujeto'] ?? ''));
    $attribute = trim((string) ($data['atributo'] ?? ''));
    $value = trim((string) ($data['valor'] ?? ''));
    $content = trim((string) ($data['contenido'] ?? ''));
    $evidence = (string) ($data['estado_evidencia'] ?? '');
    $validity = (string) ($data['estado_vigencia'] ?? 'Vigencia pendiente');

    try {
        assertNoContactPatterns([$subject, $attribute, $value, $content]);
    } catch (InvalidArgumentException $exception) {
        logRejectedAttempt($pdo, 'afirmacion', $payload, $exception->getMessage());
        throw new ValidationException($exception->getMessage());
    }

    if (
        $subject === ''
        || $attribute === ''
        || $value === ''
        || $content === ''
        || strlen($subject) > 255
        || strlen($attribute) > 255
        || !in_array($evidence, ESTADOS_EVIDENCIA, true)
        || !in_array($validity, ESTADOS_VIGENCIA, true)
    ) {
        rejectAttempt($pdo, 'afirmacion', $payload, 'Completa la afirmación y selecciona estados válidos.');
    }

    $cargoId = null;

    if (($data['cargo_id'] ?? '') !== '' && $data['cargo_id'] !== null) {
        $cargoId = positiveId($pdo, 'afirmacion', $data['cargo_id'], $payload);
        requireExistingRecord($pdo, 'cargo', 'cargo_id', $cargoId, $payload);
    }

    $personId = null;

    if (($data['persona_id'] ?? '') !== '' && $data['persona_id'] !== null) {
        $personId = positiveId($pdo, 'afirmacion', $data['persona_id'], $payload);
        requireExistingRecord($pdo, 'persona', 'persona_id', $personId, $payload);
    }

    $sourceDate = $source['fecha_del_dato'];
    $oldDataDate = $sourceDate !== null
        ? new DateTimeImmutable($sourceDate)
        : null;
    $twelveMonthsAgo = new DateTimeImmutable('today -12 months');

    if (
        $oldDataDate === null
        || $oldDataDate > new DateTimeImmutable('today')
        || ($oldDataDate < $twelveMonthsAgo && $validity !== 'Vencido')
    ) {
        $validity = 'Vigencia pendiente';
    }

    return [
        'fuente_id' => $sourceId,
        'cargo_id' => $cargoId,
        'persona_id' => $personId,
        'sujeto' => $subject,
        'atributo' => $attribute,
        'valor' => $value,
        'contenido' => $content,
        'estado_evidencia' => $evidence,
        'estado_vigencia' => $validity,
        'vigencia' => match ($validity) {
            'Vigente' => 'vigente',
            'Vencido' => 'historica',
            default => 'pendiente',
        },
        'es_sugerida_por_preverix' => $evidence === 'Sugerido por PREVERIX' ? 1 : 0,
    ];
}

function insertAffirmation(PDO $pdo, array $data, int $version, int $historical, ?int $previousId): int
{
    $statement = $pdo->prepare(
        'INSERT INTO afirmacion (
            fuente_id, cargo_id, persona_id, sujeto, atributo, valor, contenido,
            estado_evidencia, estado_vigencia, vigencia, es_sugerida_por_preverix,
            version, es_historico, afirmacion_anterior_id
         ) VALUES (
            :fuente_id, :cargo_id, :persona_id, :sujeto, :atributo, :valor, :contenido,
            :estado_evidencia, :estado_vigencia, :vigencia, :es_sugerida_por_preverix,
            :version, :es_historico, :afirmacion_anterior_id
         )',
    );
    $statement->execute($data + [
        'version' => $version,
        'es_historico' => $historical,
        'afirmacion_anterior_id' => $previousId,
    ]);

    return (int) $pdo->lastInsertId();
}

function createAffirmation(PDO $pdo, array $data): int
{
    $normalized = normalizeAffirmation($pdo, $data);

    try {
        return insertAffirmation($pdo, $normalized, 1, 0, null);
    } catch (PDOException $exception) {
        logRejectedAttempt($pdo, 'afirmacion', $data, 'La base de datos rechazó la afirmación por una restricción.');
        throw $exception;
    }
}

function createNewAffirmationVersion(PDO $pdo, int $previousId, array $replacement): int
{
    $previousStatement = $pdo->prepare('SELECT * FROM afirmacion WHERE id = :id');
    $previousStatement->execute(['id' => $previousId]);
    $previous = $previousStatement->fetch();

    if (!$previous || (int) $previous['es_historico'] === 1) {
        rejectAttempt($pdo, 'afirmacion', $replacement, 'Solo se puede versionar una afirmación vigente.');
    }

    $merged = array_merge($previous, $replacement);
    $normalized = normalizeAffirmation($pdo, $merged);

    $pdo->beginTransaction();

    try {
        $lockStatement = $pdo->prepare('SELECT version, es_historico FROM afirmacion WHERE id = :id FOR UPDATE');
        $lockStatement->execute(['id' => $previousId]);
        $lockedPrevious = $lockStatement->fetch();

        if (
            !$lockedPrevious
            || (int) $lockedPrevious['es_historico'] === 1
            || (int) $lockedPrevious['version'] !== (int) $previous['version']
        ) {
            $pdo->rollBack();
            rejectAttempt($pdo, 'afirmacion', $replacement, 'La afirmación cambió; vuelve a cargarla antes de crear una versión.');
        }

        $updateStatement = $pdo->prepare(
            'UPDATE afirmacion SET es_historico = 1 WHERE id = :id',
        );
        $updateStatement->execute(['id' => $previousId]);

        $newId = insertAffirmation(
            $pdo,
            $normalized,
            (int) $previous['version'] + 1,
            0,
            $previousId,
        );

        $pdo->commit();

        return $newId;
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        logRejectedAttempt($pdo, 'afirmacion', $replacement, 'La base de datos rechazó la nueva versión.');
        throw $exception;
    }
}

function createAction(PDO $pdo, array $data): int
{
    $payload = $data;
    $description = trim((string) ($data['descripcion'] ?? ''));
    $responsible = trim((string) ($data['responsable'] ?? ''));
    $channel = trim((string) ($data['canal'] ?? ''));
    $expeditionId = positiveId($pdo, 'accion', $data['expediente_id'] ?? null, $payload);
    $date = parseOptionalDate($pdo, $data['fecha_programada'] ?? null, 'accion', $payload);

    try {
        assertNoContactPatterns([$description, $responsible, $channel]);
    } catch (InvalidArgumentException $exception) {
        logRejectedAttempt($pdo, 'accion', $payload, $exception->getMessage());
        throw new ValidationException($exception->getMessage());
    }

    if ($description === '' || strlen($description) > 65535) {
        rejectAttempt($pdo, 'accion', $payload, 'La descripción de la acción es obligatoria.');
    }

    $statement = $pdo->prepare('SELECT id FROM expediente WHERE id = :id');
    $statement->execute(['id' => $expeditionId]);

    if ($statement->fetchColumn() === false) {
        rejectAttempt($pdo, 'accion', $payload, 'El expediente seleccionado no existe.');
    }

    $nextOrder = $pdo->prepare(
        'SELECT COALESCE(MAX(orden), 0) + 1 FROM accion WHERE expediente_id = :expediente_id',
    );
    $nextOrder->execute(['expediente_id' => $expeditionId]);
    $order = (int) $nextOrder->fetchColumn();

    $insert = $pdo->prepare(
        "INSERT INTO accion (expediente_id, descripcion, orden, estado, responsable, fecha_programada, canal)
         VALUES (:expediente_id, :descripcion, :orden, 'pendiente', :responsable, :fecha_programada, :canal)",
    );
    $insert->execute([
        'expediente_id' => $expeditionId,
        'descripcion' => $description,
        'orden' => $order,
        'responsable' => $responsible !== '' ? $responsible : null,
        'fecha_programada' => $date,
        'canal' => $channel !== '' ? $channel : null,
    ]);

    return (int) $pdo->lastInsertId();
}

function updateActionStatus(PDO $pdo, int $actionId, string $status): void
{
    $allowedStatuses = ['pendiente', 'en_progreso', 'completada'];

    if (!in_array($status, $allowedStatuses, true)) {
        rejectAttempt($pdo, 'accion', ['id' => $actionId, 'estado' => $status], 'Selecciona un estado de acción válido.');
    }

    $statement = $pdo->prepare('UPDATE accion SET estado = :estado WHERE id = :id');
    $statement->execute(['estado' => $status, 'id' => $actionId]);

    if ($statement->rowCount() === 0) {
        $exists = $pdo->prepare('SELECT id FROM accion WHERE id = :id');
        $exists->execute(['id' => $actionId]);

        if ($exists->fetchColumn() === false) {
            rejectAttempt($pdo, 'accion', ['id' => $actionId], 'La acción seleccionada no existe.');
        }
    }
}

function getActiveExpedition(PDO $pdo): ?array
{
    $statement = $pdo->prepare(
        'SELECT e.*, o.nombre AS cliente
         FROM expediente e
         JOIN organizacion o ON o.id = e.organizacion_id
         ORDER BY e.id DESC
         LIMIT 1',
    );
    $statement->execute();
    $expedition = $statement->fetch();

    return $expedition ?: null;
}

function createMatrixCells(PDO $pdo, int $expeditionId): void
{
    $priorities = [
        'Compras' => ['Gerencia' => 'Media', 'Jefatura/Superintendencia' => 'Alta', 'Profesional' => 'Alta'],
        'Contratos' => ['Gerencia' => 'Media', 'Jefatura/Superintendencia' => 'Alta', 'Profesional' => 'Media'],
        'Usuario técnico' => ['Gerencia' => 'Baja', 'Jefatura/Superintendencia' => 'Alta', 'Profesional' => 'Alta'],
    ];
    $statement = $pdo->prepare(
        'INSERT INTO celda_matriz (expediente_id, familia_funcional, nivel, prioridad, cubierta)
         VALUES (:expediente_id, :familia, :nivel, :prioridad, 0)',
    );

    foreach ($priorities as $family => $levels) {
        foreach ($levels as $level => $priority) {
            $statement->execute([
                'expediente_id' => $expeditionId,
                'familia' => $family,
                'nivel' => $level,
                'prioridad' => $priority,
            ]);
        }
    }
}

function canUseR01(PDO $pdo, int $organizationId): bool
{
    $statement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM cargo c
         JOIN afirmacion a ON a.cargo_id = c.id
         JOIN fuente f ON f.id = a.fuente_id
         WHERE c.organizacion_id = :organizacion_id
           AND c.es_simulado = 0
           AND c.estado_vigencia = 'Vigente'
           AND c.estado_evidencia IN ('Confirmado por fuente oficial', 'Corroborado por fuentes independientes')
           AND a.es_historico = 0
           AND a.es_sugerida_por_preverix = 0
           AND a.estado_vigencia = 'Vigente'
           AND a.estado_evidencia IN ('Confirmado por fuente oficial', 'Corroborado por fuentes independientes')
           AND f.origen IN ('oficial', 'oficial_empresa', 'reporte_corporativo')",
    );
    $statement->execute(['organizacion_id' => $organizationId]);

    return (int) $statement->fetchColumn() > 0;
}

function saveExpedition(PDO $pdo, array $data): int
{
    $payload = $data;
    $client = trim((string) ($data['cliente'] ?? ''));
    $country = trim((string) ($data['pais'] ?? ''));
    $offer = trim((string) ($data['oferta'] ?? ''));
    $objective = trim((string) ($data['objetivo'] ?? ''));
    $route = (string) ($data['ruta_activa'] ?? 'R00');
    $active = getActiveExpedition($pdo);
    $requestedId = $data['expediente_id'] ?? '';

    try {
        assertNoContactPatterns([$client, $country, $offer, $objective]);
    } catch (InvalidArgumentException $exception) {
        logRejectedAttempt($pdo, 'expediente', $payload, $exception->getMessage());
        throw new ValidationException($exception->getMessage());
    }

    if ($client === '' || $country === '' || $offer === '' || $objective === '') {
        rejectAttempt($pdo, 'expediente', $payload, 'Cliente, país, oferta y objetivo son obligatorios.');
    }

    if (strlen($client) > 255 || strlen($country) > 100 || !in_array($route, ['R00', 'R01'], true)) {
        rejectAttempt($pdo, 'expediente', $payload, 'Revisa el cliente, el país y la ruta seleccionada.');
    }

    if ($requestedId === '' && $active !== null) {
        logRejectedAttempt($pdo, 'expediente', $payload, 'Ya existe un expediente activo; no se permite crear otro.');
        throw new ConflictException('Ya existe un expediente en curso. Puedes editar su ficha, pero no crear otro.');
    }

    if ($requestedId !== '' && (!$active || (int) $requestedId !== (int) $active['id'])) {
        rejectAttempt($pdo, 'expediente', $payload, 'Solo se puede editar el expediente activo.');
    }

    $organizationStatement = $pdo->prepare(
        'SELECT id FROM organizacion WHERE nombre = :nombre ORDER BY id LIMIT 1',
    );
    $organizationStatement->execute(['nombre' => $client]);
    $organizationId = $organizationStatement->fetchColumn();

    if ($organizationId === false) {
        if ($route === 'R01') {
            rejectAttempt($pdo, 'expediente', $payload, 'R01 requiere evidencia oficial vigente asociada a la organización.');
        }

        $insertOrganization = $pdo->prepare(
            "INSERT INTO organizacion (nombre, tipo, pais, sector)
             VALUES (:nombre, 'cliente_objetivo', :pais, 'Minería')",
        );
        $insertOrganization->execute(['nombre' => $client, 'pais' => $country]);
        $organizationId = (int) $pdo->lastInsertId();
    } else {
        $organizationId = (int) $organizationId;
        if ($route === 'R01' && !canUseR01($pdo, $organizationId)) {
            rejectAttempt($pdo, 'expediente', $payload, 'R01 requiere un cargo con evidencia oficial vigente.');
        }
    }

    if ($active !== null) {
        $statement = $pdo->prepare(
            'UPDATE expediente
             SET organizacion_id = :organizacion_id, pais = :pais, oferta = :oferta,
                 ruta_activa = :ruta_activa, objetivo = :objetivo
             WHERE id = :id',
        );
        $statement->execute([
            'organizacion_id' => $organizationId,
            'pais' => $country,
            'oferta' => $offer,
            'ruta_activa' => $route,
            'objetivo' => $objective,
            'id' => (int) $active['id'],
        ]);

        return (int) $active['id'];
    }

    $statement = $pdo->prepare(
        "INSERT INTO expediente (
            organizacion_id, pais, oferta, ruta_activa, objetivo, modo, profundidad, formato_entrega
         ) VALUES (:organizacion_id, :pais, :oferta, 'R00', :objetivo, 'desde_cero', 'estandar', 'web')",
    );
    $statement->execute([
        'organizacion_id' => $organizationId,
        'pais' => $country,
        'oferta' => $offer,
        'objetivo' => $objective,
    ]);
    $expeditionId = (int) $pdo->lastInsertId();
    createMatrixCells($pdo, $expeditionId);

    return $expeditionId;
}
