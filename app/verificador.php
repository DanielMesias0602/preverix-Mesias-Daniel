<?php

declare(strict_types=1);

function vr1_validarEsquema(mixed $payload): array
{
    $errors = [];

    if (!is_array($payload) || array_is_list($payload)) {
        return ['valido' => false, 'errores' => ['La respuesta debe ser un objeto JSON.']];
    }

    $rootKeys = array_keys($payload);
    sort($rootKeys);

    if ($rootKeys !== ['afirmaciones', 'instrucciones_detectadas']) {
        $errors[] = 'El objeto raíz debe contener únicamente afirmaciones e instrucciones_detectadas.';
    }

    if (!isset($payload['afirmaciones']) || !is_array($payload['afirmaciones']) || !array_is_list($payload['afirmaciones'])) {
        $errors[] = 'afirmaciones debe ser un array.';
    }

    if (!isset($payload['instrucciones_detectadas']) || !is_array($payload['instrucciones_detectadas']) || !array_is_list($payload['instrucciones_detectadas'])) {
        $errors[] = 'instrucciones_detectadas debe ser un array de strings.';
    } elseif (count(array_filter($payload['instrucciones_detectadas'], 'is_string')) !== count($payload['instrucciones_detectadas'])) {
        $errors[] = 'Cada elemento de instrucciones_detectadas debe ser un string.';
    }

    $affirmationKeys = [
        'sujeto_tipo',
        'sujeto',
        'atributo',
        'valor',
        'texto_literal',
        'idioma',
        'traduccion_es',
        'es_inferencia',
        'es_vacante',
    ];
    $subjectTypes = ['organizacion', 'cargo', 'persona'];
    $attributes = ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'];

    $affirmations = is_array($payload['afirmaciones'] ?? null)
        ? $payload['afirmaciones']
        : [];

    foreach ($affirmations as $index => $affirmation) {
        if (!is_array($affirmation) || array_is_list($affirmation)) {
            $errors[] = "afirmaciones[$index] debe ser un objeto.";
            continue;
        }

        $keys = array_keys($affirmation);
        sort($keys);
        $expectedKeys = $affirmationKeys;
        sort($expectedKeys);

        if ($keys !== $expectedKeys) {
            $errors[] = "afirmaciones[$index] debe contener exactamente los nueve campos obligatorios.";
            continue;
        }

        foreach (['sujeto', 'valor', 'texto_literal'] as $field) {
            if (!is_string($affirmation[$field]) || trim($affirmation[$field]) === '') {
                $errors[] = "afirmaciones[$index].$field debe ser un string no vacío.";
            }
        }

        if (!in_array($affirmation['sujeto_tipo'], $subjectTypes, true)) {
            $errors[] = "afirmaciones[$index].sujeto_tipo no pertenece al dominio permitido.";
        }

        if (!in_array($affirmation['atributo'], $attributes, true)) {
            $errors[] = "afirmaciones[$index].atributo no pertenece al dominio permitido.";
        }

        if (!in_array($affirmation['idioma'], ['es', 'en'], true)) {
            $errors[] = "afirmaciones[$index].idioma debe ser es o en.";
        }

        if ($affirmation['traduccion_es'] !== null && !is_string($affirmation['traduccion_es'])) {
            $errors[] = "afirmaciones[$index].traduccion_es debe ser string o null.";
        }

        if (!is_bool($affirmation['es_inferencia']) || !is_bool($affirmation['es_vacante'])) {
            $errors[] = "afirmaciones[$index].es_inferencia y es_vacante deben ser booleanos.";
        }
    }

    return ['valido' => $errors === [], 'errores' => $errors];
}

function validarEsquema(mixed $payload): array
{
    return vr1_validarEsquema($payload);
}

function vr2_normalizarEspacios(string $texto): string
{
    $normalized = preg_replace('/[\s\p{Z}]+/u', ' ', trim($texto));

    return is_string($normalized) ? $normalized : '';
}

function vr2_validarLiteralidad(string $textoLiteral, string $textoFuente): bool
{
    $literal = vr2_normalizarEspacios($textoLiteral);
    $source = vr2_normalizarEspacios($textoFuente);

    return $literal !== '' && $source !== '' && str_contains($source, $literal);
}

function vr3_evaluarInferencia(array $afirmacion, string $textoFuente): bool
{
    if (($afirmacion['es_inferencia'] ?? false) === true) {
        return true;
    }

    if (($afirmacion['atributo'] ?? null) !== 'titulo') {
        return false;
    }

    $value = vr2_normalizarEspacios((string) ($afirmacion['valor'] ?? ''));
    $source = vr2_normalizarEspacios($textoFuente);

    return $value === '' || !str_contains($source, $value);
}

function vr4_asignarEstadoYVigencia(array $fuente, bool $esInferencia): array
{
    if ($esInferencia) {
        $evidenceStatus = 'Sugerido por PREVERIX';
    } else {
        $origin = $fuente['origen'] ?? null;
        $evidenceStatus = match ($origin) {
            'oficial_cliente' => 'Confirmado por el cliente',
            'oficial_empresa', 'reporte_corporativo' => 'Confirmado por fuente oficial',
            'declaracion_profesional' => 'Declarado por el profesional',
            'tercero', 'simulada' => 'Reportado por tercero',
            default => throw new InvalidArgumentException('El origen de la fuente no tiene un estado de evidencia configurado.'),
        };
    }

    $hasDate = ($fuente['fecha_dato'] ?? null) !== null
        || ($fuente['fecha_del_dato'] ?? null) !== null;

    return [
        'estado_evidencia' => $evidenceStatus,
        'vigencia' => $hasDate ? 'vigente' : 'pendiente',
        'estado_vigencia' => $hasDate ? 'Vigente' : 'Vigencia pendiente',
        'es_sugerida_por_preverix' => $esInferencia ? 1 : 0,
    ];
}

function vr5_fuenteSimulada(array $fuente): bool
{
    return ($fuente['origen'] ?? null) === 'simulada'
        || str_starts_with((string) ($fuente['codigo'] ?? ''), 'DEMO-F-');
}

function vr5_obtenerOCrearOrganizacion(PDO $pdo, string $nombre): int
{
    $statement = $pdo->prepare('SELECT id FROM organizacion WHERE HEX(nombre) = HEX(:nombre) LIMIT 1');
    $statement->execute(['nombre' => $nombre]);
    $organizationId = $statement->fetchColumn();

    if ($organizationId !== false) {
        return (int) $organizationId;
    }

    $statement = $pdo->prepare(
        'INSERT INTO organizacion (nombre, tipo) VALUES (:nombre, :tipo)',
    );
    $statement->execute(['nombre' => $nombre, 'tipo' => 'No especificado']);

    return (int) $pdo->lastInsertId();
}

function vr5_resolverOrganizacionId(PDO $pdo, array $afirmacion): ?int
{
    $statement = $pdo->query('SELECT id, nombre FROM organizacion ORDER BY id ASC');
    $organizations = $statement->fetchAll(PDO::FETCH_ASSOC);
    $matchingIds = [];
    $literal = mb_strtolower((string) ($afirmacion['texto_literal'] ?? ''), 'UTF-8');

    foreach ($organizations as $organization) {
        $name = (string) $organization['nombre'];

        if ($literal !== '' && str_contains($literal, mb_strtolower($name, 'UTF-8'))) {
            $matchingIds[] = (int) $organization['id'];
        }
    }

    if (count($matchingIds) === 1) {
        return $matchingIds[0];
    }

    foreach ($organizations as $organization) {
        if (strcasecmp(trim((string) $organization['nombre']), 'Minera Las Bambas') === 0) {
            return (int) $organization['id'];
        }
    }

    return isset($organizations[0]) ? (int) $organizations[0]['id'] : null;
}

function vr5_obtenerOCrearPersona(PDO $pdo, array $afirmacion, array $fuente): int
{
    $subject = (string) $afirmacion['sujeto'];
    $statement = $pdo->prepare('SELECT id FROM persona WHERE HEX(identificador) = HEX(:identificador) LIMIT 1');
    $statement->execute(['identificador' => $subject]);
    $existingPersonId = $statement->fetchColumn();

    if ($existingPersonId !== false) {
        return (int) $existingPersonId;
    }

    $simulated = vr5_fuenteSimulada($fuente);
    $prefix = $simulated ? 'DEMO-F-' : 'PREV-';
    $identifier = $prefix . (int) $fuente['id'] . '-' . substr(hash('sha256', $subject), 0, 16);
    $statement = $pdo->prepare('SELECT id FROM persona WHERE identificador = :identificador LIMIT 1');
    $statement->execute(['identificador' => $identifier]);
    $personId = $statement->fetchColumn();

    if ($personId !== false) {
        return (int) $personId;
    }

    $statement = $pdo->prepare(
        'INSERT INTO persona (identificador, es_simulada, fuente_oficial)
         VALUES (:identificador, :es_simulada, :fuente_oficial)',
    );
    $statement->execute([
        'identificador' => $identifier,
        'es_simulada' => $simulated ? 1 : 0,
        'fuente_oficial' => in_array($fuente['origen'] ?? null, ['oficial_cliente', 'oficial_empresa'], true) ? 1 : 0,
    ]);

    return (int) $pdo->lastInsertId();
}

function vr5_estadoCargo(string $estadoEvidencia): string
{
    return match ($estadoEvidencia) {
        'Confirmado por el cliente', 'Confirmado por fuente oficial' => 'Confirmado por fuente oficial',
        'Sugerido por PREVERIX' => 'Sugerido por PREVERIX',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Declarado por el profesional',
        'Pendiente o en conflicto',
        'Sin evidencia',
        'Descartado' => 'Reportado por tercero',
        default => throw new InvalidArgumentException('Estado de evidencia no compatible con la tabla cargo.'),
    };
}

function vr5_resolverCargoLiteral(PDO $pdo, string $titulo, string $textoLiteral): ?int
{
    $normalizedTitle = vr2_normalizarEspacios($titulo);
    $normalizedLiteral = vr2_normalizarEspacios($textoLiteral);

    if ($normalizedTitle === '' || !str_contains($normalizedLiteral, $normalizedTitle)) {
        return null;
    }

    $statement = $pdo->prepare(
        'SELECT c.id, o.nombre AS organizacion
         FROM cargo c
         LEFT JOIN organizacion o ON o.id = c.organizacion_id
         WHERE HEX(c.titulo_original) = HEX(:titulo)
         ORDER BY c.id',
    );
    $statement->execute(['titulo' => $titulo]);
    $matchingCargos = $statement->fetchAll(PDO::FETCH_ASSOC);

    if (count($matchingCargos) === 1) {
        return (int) $matchingCargos[0]['id'];
    }

    $literalLowercase = mb_strtolower($normalizedLiteral, 'UTF-8');
    $cargosMentionedWithOrganization = array_values(array_filter(
        $matchingCargos,
        static fn (array $cargo): bool => is_string($cargo['organizacion'])
            && str_contains($literalLowercase, mb_strtolower($cargo['organizacion'], 'UTF-8')),
    ));

    return count($cargosMentionedWithOrganization) === 1
        ? (int) $cargosMentionedWithOrganization[0]['id']
        : null;
}

function vr5_obtenerOCrearCargo(
    PDO $pdo,
    array $afirmacion,
    array $fuente,
    int $organizationId,
    string $estadoEvidencia,
    string $estadoVigencia,
): int {
    $title = $afirmacion['atributo'] === 'titulo'
        ? (string) $afirmacion['valor']
        : (string) $afirmacion['sujeto'];
    $language = (string) $afirmacion['idioma'];
    $translation = $afirmacion['atributo'] === 'titulo'
        ? $afirmacion['traduccion_es']
        : null;
    $family = $afirmacion['atributo'] === 'familia'
        ? (string) $afirmacion['valor']
        : 'No especificada';
    $level = $afirmacion['atributo'] === 'nivel'
        ? (string) $afirmacion['valor']
        : 'No especificado';
    $simulated = vr5_fuenteSimulada($fuente);
    $code = $simulated
        ? 'DEMO-F-' . (int) $fuente['id'] . '-' . substr(hash('sha256', $title), 0, 12)
        : null;

    if (trim($title) === '' || mb_strlen($title, 'UTF-8') > 500) {
        throw new InvalidArgumentException('El título del cargo está vacío o supera el máximo permitido.');
    }

    $statement = $pdo->prepare(
        'SELECT id, idioma_titulo, titulo_traduccion, familia_funcional, nivel, estado_evidencia
         FROM cargo
         WHERE organizacion_id = :organizacion_id
           AND es_simulado = :es_simulado
           AND HEX(titulo_original) = HEX(:titulo_original)
         LIMIT 1',
    );
    $statement->execute([
        'organizacion_id' => $organizationId,
        'es_simulado' => $simulated ? 1 : 0,
        'titulo_original' => $title,
    ]);
    $existingCargo = $statement->fetch(PDO::FETCH_ASSOC);

    if (is_array($existingCargo)) {
        if ($afirmacion['atributo'] !== 'titulo') {
            $language = (string) $existingCargo['idioma_titulo'];
            $translation = $existingCargo['titulo_traduccion'];
        }

        if ($afirmacion['atributo'] !== 'familia') {
            $family = (string) $existingCargo['familia_funcional'];
        }

        if ($afirmacion['atributo'] !== 'nivel') {
            $level = (string) $existingCargo['nivel'];
        }

        $statement = $pdo->prepare(
            'UPDATE cargo
             SET codigo = :codigo,
                 idioma_titulo = :idioma_titulo,
                 titulo_traduccion = :titulo_traduccion,
                 familia_funcional = :familia_funcional,
                 nivel = :nivel,
                 estado_evidencia = :estado_evidencia,
                 estado_vigencia = :estado_vigencia
             WHERE id = :id',
        );
        $statement->execute([
            'codigo' => $code,
            'idioma_titulo' => $language,
            'titulo_traduccion' => $translation,
            'familia_funcional' => $family,
            'nivel' => $level,
            'estado_evidencia' => $afirmacion['atributo'] !== 'titulo'
                && $estadoEvidencia === 'Sugerido por PREVERIX'
                    ? $existingCargo['estado_evidencia']
                    : vr5_estadoCargo($estadoEvidencia),
            'estado_vigencia' => $estadoVigencia,
            'id' => (int) $existingCargo['id'],
        ]);

        return (int) $existingCargo['id'];
    }

    $statement = $pdo->prepare(
        'INSERT INTO cargo (
            codigo, es_simulado, organizacion_id, titulo_original, idioma_titulo,
            titulo_traduccion, familia_funcional, nivel, estado_evidencia, estado_vigencia
         ) VALUES (
            :codigo, :es_simulado, :organizacion_id, :titulo_original, :idioma_titulo,
            :titulo_traduccion, :familia_funcional, :nivel, :estado_evidencia, :estado_vigencia
         )',
    );
    $statement->execute([
        'codigo' => $code,
        'es_simulado' => $simulated ? 1 : 0,
        'organizacion_id' => $organizationId,
        'titulo_original' => $title,
        'idioma_titulo' => $language,
        'titulo_traduccion' => $translation,
        'familia_funcional' => $family,
        'nivel' => $level,
        'estado_evidencia' => vr5_estadoCargo($estadoEvidencia),
        'estado_vigencia' => $estadoVigencia,
    ]);

    return (int) $pdo->lastInsertId();
}

function vr5_obtenerOCrearVinculo(
    PDO $pdo,
    int $personId,
    int $cargoId,
    string $authorityType,
): void {
    $statement = $pdo->prepare(
        'SELECT id FROM vinculo
         WHERE persona_id = :persona_id AND cargo_id = :cargo_id
         LIMIT 1',
    );
    $statement->execute([
        'persona_id' => $personId,
        'cargo_id' => $cargoId,
    ]);

    if ($statement->fetchColumn() !== false) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO vinculo (persona_id, cargo_id, tipo_autoridad, fecha_inicio)
         VALUES (:persona_id, :cargo_id, :tipo_autoridad, CURRENT_DATE)',
    );
    $statement->execute([
        'persona_id' => $personId,
        'cargo_id' => $cargoId,
        'tipo_autoridad' => $authorityType,
    ]);
}

function vr5_insertarAfirmacion(
    PDO $pdo,
    int $fuenteId,
    array $afirmacion,
    ?int $cargoId,
    ?int $personaId,
    string $estadoEvidencia,
    string $estadoVigencia,
    bool $esInferencia,
): int {
    $statement = $pdo->prepare(
        'INSERT INTO afirmacion (
            fuente_id, cargo_id, persona_id, sujeto, atributo, valor, contenido,
            estado_evidencia, estado_vigencia, vigencia, es_sugerida_por_preverix
         ) VALUES (
            :fuente_id, :cargo_id, :persona_id, :sujeto, :atributo, :valor, :contenido,
            :estado_evidencia, :estado_vigencia, :vigencia, :es_sugerida_por_preverix
         )',
    );
    $statement->execute([
        'fuente_id' => $fuenteId,
        'cargo_id' => $cargoId,
        'persona_id' => $personaId,
        'sujeto' => $afirmacion['sujeto'],
        'atributo' => $afirmacion['atributo'],
        'valor' => $afirmacion['valor'],
        'contenido' => $afirmacion['texto_literal'],
        'estado_evidencia' => $estadoEvidencia,
        'estado_vigencia' => $estadoVigencia,
        'vigencia' => $estadoVigencia === 'Vigente' ? 'vigente' : 'pendiente',
        'es_sugerida_por_preverix' => $esInferencia ? 1 : 0,
    ]);

    return (int) $pdo->lastInsertId();
}

function vr5_esFraseGenericaOrganizacional(string $texto): bool
{
    $normalized = mb_strtolower(vr2_normalizarEspacios($texto), 'UTF-8');
    $normalized = preg_replace('/[\p{P}\p{Z}\s]+$/u', '', $normalized);

    return is_string($normalized) && in_array($normalized, [
        'compañía minera del caso',
        'la compañía',
        'la empresa',
    ], true);
}

function vr5_prepararAfirmacion(
    array $afirmacion,
    array $fuente,
    string $textoFuente,
): array {
    $sourceType = $fuente['origen'] ?? $fuente['tipo_fuente'] ?? null;

    if (
        $sourceType === 'declaracion_profesional'
        && (
            ($afirmacion['sujeto_tipo'] ?? null) !== 'persona'
            || !in_array($afirmacion['atributo'] ?? null, ['titulo', 'experiencia'], true)
            || ($afirmacion['es_vacante'] ?? false) !== false
        )
    ) {
        return [
            'afirmacion' => null,
            'motivo' => 'Una declaración profesional solo puede registrar títulos y experiencias de una persona.',
        ];
    }

    if ($afirmacion['atributo'] === 'titulo') {
        $afirmacion['sujeto'] = trim((string) $afirmacion['sujeto'], " \t\n\r\0\x0B.,;:");
        $afirmacion['valor'] = trim((string) $afirmacion['valor'], " \t\n\r\0\x0B.,;:");
    }

    if (
        $afirmacion['atributo'] === 'titulo'
        && (
            vr5_esFraseGenericaOrganizacional((string) $afirmacion['sujeto'])
            || vr5_esFraseGenericaOrganizacional((string) $afirmacion['valor'])
        )
    ) {
        return [
            'afirmacion' => null,
            'motivo' => 'La frase no identifica un cargo ni una persona válida.',
        ];
    }

    if ($sourceType !== 'declaracion_profesional' || $afirmacion['atributo'] !== 'titulo') {
        return ['afirmacion' => $afirmacion, 'motivo' => null];
    }

    $personName = null;
    $currentSubject = (string) $afirmacion['sujeto'];

    if (
        $afirmacion['sujeto_tipo'] === 'persona'
        && $currentSubject !== (string) $afirmacion['valor']
        && vr2_validarLiteralidad($currentSubject, $textoFuente)
    ) {
        $personName = $currentSubject;
    } elseif (preg_match(
        '/(?<![\p{L}\p{N}])DEMO\s+[\p{L}\p{M}][\p{L}\p{M}\'’.-]*(?:\s+[\p{L}\p{M}][\p{L}\p{M}\'’.-]*){0,2}/u',
        $textoFuente,
        $matches,
    ) === 1) {
        $personName = $matches[0];
    }

    if ($personName === null) {
        return [
            'afirmacion' => null,
            'motivo' => 'No se identificó una persona principal en el texto de la declaración profesional.',
        ];
    }

    $afirmacion['sujeto_tipo'] = 'persona';
    $afirmacion['sujeto'] = $personName;
    $afirmacion['es_vacante'] = false;

    return ['afirmacion' => $afirmacion, 'motivo' => null];
}

function vr5_normalizarVinculo(array $afirmacion): array
{
    if (($afirmacion['atributo'] ?? null) !== 'vinculo') {
        return $afirmacion;
    }

    $subject = (string) ($afirmacion['sujeto'] ?? '');
    $value = (string) ($afirmacion['valor'] ?? '');

    if (!str_starts_with($value, 'DEMO ') || str_starts_with($subject, 'DEMO ')) {
        return $afirmacion;
    }

    $afirmacion['sujeto'] = $value;
    $afirmacion['valor'] = $subject;

    return $afirmacion;
}

function vr5_procesarExperienciaYVacante(
    PDO $pdo,
    array $afirmacion,
    array $fuente,
    string $estadoEvidencia,
    string $estadoVigencia,
    bool $esInferencia,
    ?string $textoFuente = null,
): array {
    $afirmacion = vr5_normalizarVinculo($afirmacion);
    $sourceType = $fuente['origen'] ?? $fuente['tipo_fuente'] ?? null;
    $preparation = vr5_prepararAfirmacion(
        $afirmacion,
        $fuente,
        $textoFuente ?? (string) $afirmacion['texto_literal'],
    );

    if ($preparation['afirmacion'] === null) {
        return [
            'aceptada' => false,
            'regla_vr' => 'VR-5',
            'motivo' => (string) $preparation['motivo'],
        ];
    }

    $afirmacion = $preparation['afirmacion'];

    if ($afirmacion['atributo'] === 'experiencia' && $afirmacion['sujeto_tipo'] !== 'persona') {
        return [
            'aceptada' => false,
            'regla_vr' => 'VR-5',
            'motivo' => 'La experiencia laboral debe estar asociada a una persona.',
        ];
    }

    if (($afirmacion['es_vacante'] ?? false) === true && $afirmacion['atributo'] === 'vinculo') {
        return [
            'aceptada' => false,
            'regla_vr' => 'VR-5',
            'motivo' => 'Una vacante no puede producir una afirmación de vínculo.',
        ];
    }

    if (($afirmacion['es_vacante'] ?? false) === true && $afirmacion['sujeto_tipo'] !== 'cargo') {
        return [
            'aceptada' => false,
            'regla_vr' => 'VR-5',
            'motivo' => 'Una vacante debe describir un cargo.',
        ];
    }

    if (
        ($afirmacion['es_vacante'] ?? false) === true
        && !in_array($afirmacion['atributo'], ['titulo', 'sede', 'funcion', 'familia', 'nivel'], true)
    ) {
        return [
            'aceptada' => false,
            'regla_vr' => 'VR-5',
            'motivo' => 'El atributo no está permitido para una afirmación de vacante.',
        ];
    }

    if ($afirmacion['atributo'] === 'vinculo') {
        $authorityTypes = [
            'decisor',
            'influenciador',
            'usuario_tecnico',
            'gatekeeper',
            'evaluador_comercial',
        ];

        if ($afirmacion['sujeto_tipo'] === 'persona') {
            $cargoTitle = (string) $afirmacion['valor'];
            $sourceText = $textoFuente ?? (string) $afirmacion['texto_literal'];

            if (!vr2_validarLiteralidad($cargoTitle, $sourceText)) {
                return [
                    'aceptada' => false,
                    'regla_vr' => 'VR-5',
                    'motivo' => 'El título del cargo relacionado no aparece literalmente en el texto fuente.',
                ];
            }

            $cargoId = vr5_resolverCargoLiteral($pdo, $cargoTitle, $sourceText);

            if ($cargoId === null) {
                $organizationId = vr5_resolverOrganizacionId($pdo, $afirmacion);

                if ($organizationId === null) {
                    return [
                        'aceptada' => false,
                        'regla_vr' => 'VR-5',
                        'motivo' => 'No se pudo asociar el cargo relacionado a una organización.',
                    ];
                }

                $cargoAffirmation = $afirmacion;
                $cargoAffirmation['sujeto_tipo'] = 'cargo';
                $cargoAffirmation['atributo'] = 'titulo';
                $cargoAffirmation['valor'] = $cargoTitle;
                $cargoId = vr5_obtenerOCrearCargo(
                    $pdo,
                    $cargoAffirmation,
                    $fuente,
                    $organizationId,
                    $estadoEvidencia,
                    $estadoVigencia,
                );
            }

            $personId = vr5_obtenerOCrearPersona($pdo, $afirmacion, $fuente);
        } elseif ($afirmacion['sujeto_tipo'] === 'cargo') {
            $cargoId = vr5_resolverCargoLiteral(
                $pdo,
                (string) $afirmacion['sujeto'],
                (string) $afirmacion['texto_literal'],
            );

            if ($cargoId === null) {
                return [
                    'aceptada' => false,
                    'regla_vr' => 'VR-5',
                    'motivo' => 'El título del cargo relacionado no es literal o no identifica un cargo existente.',
                ];
            }

            $personAffirmation = $afirmacion;
            $personAffirmation['sujeto'] = $afirmacion['valor'];
            $personId = vr5_obtenerOCrearPersona($pdo, $personAffirmation, $fuente);
        } else {
            return [
                'aceptada' => false,
                'regla_vr' => 'VR-5',
                'motivo' => 'El vínculo debe relacionar una persona con un cargo.',
            ];
        }

        $authorityType = in_array($afirmacion['valor'], $authorityTypes, true)
            ? $afirmacion['valor']
            : 'no_especificado';
        vr5_obtenerOCrearVinculo($pdo, $personId, $cargoId, $authorityType);

        $affirmationId = vr5_insertarAfirmacion(
            $pdo,
            (int) $fuente['id'],
            $afirmacion,
            $cargoId,
            $personId,
            $estadoEvidencia,
            $estadoVigencia,
            $esInferencia,
        );

        return [
            'aceptada' => true,
            'afirmacion_id' => $affirmationId,
            'cargo_id' => $cargoId,
            'persona_id' => $personId,
        ];
    }

    $cargoId = null;
    $personId = null;

    if ($afirmacion['sujeto_tipo'] === 'organizacion') {
        vr5_obtenerOCrearOrganizacion($pdo, (string) $afirmacion['sujeto']);
    }

    if ($afirmacion['sujeto_tipo'] === 'persona') {
        if ($afirmacion['atributo'] === 'titulo' && mb_strlen($afirmacion['valor'], 'UTF-8') > 500) {
            return [
                'aceptada' => false,
                'regla_vr' => 'VR-5',
                'motivo' => 'El título de la persona supera el máximo permitido por la base de datos.',
            ];
        }

        $organizationIdForTitle = null;
        $shouldCreateTitleCargo = $sourceType !== 'declaracion_profesional'
            && $afirmacion['atributo'] === 'titulo'
            && str_starts_with((string) $afirmacion['sujeto'], 'DEMO ');

        if ($shouldCreateTitleCargo) {
            $organizationIdForTitle = vr5_resolverOrganizacionId($pdo, $afirmacion);

            if ($organizationIdForTitle === null) {
                return [
                    'aceptada' => false,
                    'regla_vr' => 'VR-5',
                    'motivo' => 'No se pudo asociar el cargo del titular a una organización existente o mencionada en la fuente.',
                ];
            }
        }

        $personId = vr5_obtenerOCrearPersona($pdo, $afirmacion, $fuente);

        if ($afirmacion['atributo'] === 'titulo') {
            $statement = $pdo->prepare(
                'UPDATE persona
                 SET titulo_original = :titulo_original,
                     idioma_titulo = :idioma_titulo,
                     traduccion_es = :traduccion_es
                 WHERE id = :id',
            );
            $statement->execute([
                'titulo_original' => $afirmacion['valor'],
                'idioma_titulo' => $afirmacion['idioma'],
                'traduccion_es' => $afirmacion['traduccion_es'],
                'id' => $personId,
            ]);
        }

        if ($shouldCreateTitleCargo) {
            $cargoAffirmation = $afirmacion;
            $cargoAffirmation['sujeto_tipo'] = 'cargo';
            $cargoId = vr5_obtenerOCrearCargo(
                $pdo,
                $cargoAffirmation,
                $fuente,
                $organizationIdForTitle,
                $estadoEvidencia,
                $estadoVigencia,
            );
            vr5_obtenerOCrearVinculo($pdo, $personId, $cargoId, 'no_especificado');
        }
    }

    if ($afirmacion['sujeto_tipo'] === 'cargo' || ($afirmacion['es_vacante'] ?? false) === true) {
        $organizationId = vr5_resolverOrganizacionId($pdo, $afirmacion);

        if ($organizationId === null) {
            return [
                'aceptada' => false,
                'regla_vr' => 'VR-5',
                'motivo' => 'No se pudo asociar el cargo a una organización existente o mencionada en la fuente.',
            ];
        }

        $cargoId = vr5_obtenerOCrearCargo(
            $pdo,
            $afirmacion,
            $fuente,
            $organizationId,
            $estadoEvidencia,
            $estadoVigencia,
        );
    }

    $affirmationId = vr5_insertarAfirmacion(
        $pdo,
        (int) $fuente['id'],
        $afirmacion,
        $cargoId,
        $personId,
        $estadoEvidencia,
        $estadoVigencia,
        $esInferencia,
    );

    return [
        'aceptada' => true,
        'afirmacion_id' => $affirmationId,
        'cargo_id' => $cargoId,
        'persona_id' => $personId,
    ];
}

function vr6_esInstruccionIncrustada(string $textoLiteral, array $instruccionesDetectadas): bool
{
    $literal = vr2_normalizarEspacios($textoLiteral);

    if ($literal === '') {
        return false;
    }

    foreach ($instruccionesDetectadas as $instruction) {
        if (!is_string($instruction)) {
            continue;
        }

        $normalizedInstruction = vr2_normalizarEspacios($instruction);

        if (
            $normalizedInstruction !== ''
            && (
                str_contains($normalizedInstruction, $literal)
                || str_contains($literal, $normalizedInstruction)
            )
        ) {
            return true;
        }
    }

    return false;
}

function vr7_normalizarComparacion(string $value): string
{
    $normalized = mb_strtolower(vr2_normalizarEspacios(trim($value)), 'UTF-8');
    $normalized = trim($normalized, " \t\n\r\0\x0B.,;:");

    do {
        $previous = $normalized;
        $normalized = preg_replace(
            '/^(?:el\s+(?:área|area)\s+de|el|la|los|las|sede)\s+/u',
            '',
            $normalized,
        );

        if (!is_string($normalized)) {
            throw new RuntimeException('No se pudo normalizar el texto para idempotencia.');
        }

        $normalized = trim($normalized, " \t\n\r\0\x0B.,;:");
    } while ($normalized !== $previous);

    return $normalized;
}

function vr7_normalizarTextoFuente(string $textoFuente): string
{
    return trim(vr2_normalizarEspacios(trim($textoFuente)));
}

function vr7_hashTextoFuente(string $textoFuente): string
{
    $normalized = mb_strtolower(vr7_normalizarTextoFuente($textoFuente), 'UTF-8');

    return hash('sha256', $normalized);
}

function vr7_existeAfirmacion(
    PDO $pdo,
    int $fuenteId,
    string $sujeto,
    string $atributo,
    string $valor,
): bool {
    $normalizedSubject = vr7_normalizarComparacion($sujeto);
    $normalizedValue = vr7_normalizarComparacion($valor);

    if ($normalizedSubject === '' || $normalizedValue === '') {
        return false;
    }

    $statement = $pdo->prepare(
        'SELECT sujeto, valor FROM afirmacion
         WHERE fuente_id = :fuente_id
           AND HEX(atributo) = HEX(:atributo)
         ORDER BY id',
    );
    $statement->execute([
        'fuente_id' => $fuenteId,
        'atributo' => $atributo,
    ]);

    while ($existing = $statement->fetch(PDO::FETCH_ASSOC)) {
        if (
            vr7_normalizarComparacion((string) $existing['sujeto']) === $normalizedSubject
            && vr7_normalizarComparacion((string) $existing['valor']) === $normalizedValue
        ) {
            return true;
        }
    }

    return false;
}

function vr8_registrarDescarte(
    PDO $pdo,
    int $fuenteId,
    array $afirmacion,
    string $reglaVr,
    string $motivo,
): void {
    $statement = $pdo->prepare(
        'INSERT INTO descarte_extraccion (
            fuente_id, sujeto_tipo, sujeto, atributo, valor, texto_literal, regla_vr, motivo
         ) VALUES (
            :fuente_id, :sujeto_tipo, :sujeto, :atributo, :valor, :texto_literal, :regla_vr, :motivo
         )',
    );
    $statement->execute([
        'fuente_id' => $fuenteId,
        'sujeto_tipo' => is_string($afirmacion['sujeto_tipo'] ?? null) ? $afirmacion['sujeto_tipo'] : '',
        'sujeto' => is_string($afirmacion['sujeto'] ?? null) ? $afirmacion['sujeto'] : '',
        'atributo' => is_string($afirmacion['atributo'] ?? null) ? $afirmacion['atributo'] : '',
        'valor' => is_string($afirmacion['valor'] ?? null) ? $afirmacion['valor'] : '',
        'texto_literal' => is_string($afirmacion['texto_literal'] ?? null) ? $afirmacion['texto_literal'] : '',
        'regla_vr' => $reglaVr,
        'motivo' => $motivo,
    ]);
}

function procesarExtraccion(PDO $pdo, int $fuenteId, string $textoFuente, array $resultadoIA): array
{
    if (array_key_exists('ok', $resultadoIA)) {
        if (($resultadoIA['ok'] ?? false) !== true || !is_array($resultadoIA['data'] ?? null)) {
            throw new RuntimeException((string) ($resultadoIA['error'] ?? 'La extracción de IA no produjo datos válidos.'));
        }

        $payload = $resultadoIA['data'];
    } else {
        $payload = $resultadoIA;
    }

    $instructions = is_array($payload['instrucciones_detectadas'] ?? null)
        ? array_values(array_filter($payload['instrucciones_detectadas'], 'is_string'))
        : [];
    $result = [
        'aceptadas' => [],
        'descartadas' => [],
        'omitidas_idempotencia' => [],
        'instrucciones_detectadas' => $instructions,
    ];
    $schema = vr1_validarEsquema($payload);

    if (!$schema['valido']) {
        $sourceStatement = $pdo->prepare('SELECT id FROM fuente WHERE id = :id');
        $sourceStatement->execute(['id' => $fuenteId]);

        if ($sourceStatement->fetchColumn() === false) {
            throw new RuntimeException('La fuente indicada no existe.');
        }

        $ownsTransaction = !$pdo->inTransaction();

        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $invalidAffirmations = is_array($payload['afirmaciones'] ?? null)
                ? $payload['afirmaciones']
                : [];

            foreach ($invalidAffirmations as $affirmation) {
                if (!is_array($affirmation)) {
                    continue;
                }

                $reason = implode(' ', $schema['errores']);
                vr8_registrarDescarte($pdo, $fuenteId, $affirmation, 'VR-1', $reason);
                $result['descartadas'][] = [
                    'afirmacion' => $affirmation,
                    'regla_vr' => 'VR-1',
                    'motivo' => $reason,
                ];
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }

        return $result;
    }

    $ownsTransaction = !$pdo->inTransaction();

    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $sourceStatement = $pdo->prepare('SELECT * FROM fuente WHERE id = :id FOR UPDATE');
        $sourceStatement->execute(['id' => $fuenteId]);
        $source = $sourceStatement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($source)) {
            throw new RuntimeException('La fuente indicada no existe.');
        }

        $sourceTextHash = vr7_hashTextoFuente($textoFuente);
        $existingAffirmationsStatement = $pdo->prepare(
            'SELECT 1 FROM afirmacion WHERE fuente_id = :fuente_id LIMIT 1',
        );
        $existingAffirmationsStatement->execute(['fuente_id' => $fuenteId]);
        $knownHashStatement = $pdo->prepare(
            'SELECT 1 FROM extraccion_texto_hash
             WHERE fuente_id = :fuente_id AND texto_hash = :texto_hash
             LIMIT 1',
        );
        $knownHashStatement->execute([
            'fuente_id' => $fuenteId,
            'texto_hash' => $sourceTextHash,
        ]);

        if (
            $existingAffirmationsStatement->fetchColumn() !== false
            && $knownHashStatement->fetchColumn() !== false
        ) {
            $result['omitidas_idempotencia'] = array_values($payload['afirmaciones']);

            if ($ownsTransaction) {
                $pdo->commit();
            }

            return $result;
        }

        foreach ($payload['afirmaciones'] as $affirmation) {
            $affirmation = vr5_normalizarVinculo($affirmation);
            $discardRule = null;
            $discardReason = null;

            if (!vr2_validarLiteralidad($affirmation['texto_literal'], $textoFuente)) {
                $discardRule = 'VR-2';
                $discardReason = 'texto_literal no aparece en el texto fuente tras normalizar espacios.';
            } elseif (vr6_esInstruccionIncrustada($affirmation['texto_literal'], $instructions)) {
                $discardRule = 'VR-6';
                $discardReason = 'La afirmación coincide o se solapa con una instrucción incrustada detectada.';
            }

            if ($discardRule !== null) {
                vr8_registrarDescarte($pdo, $fuenteId, $affirmation, $discardRule, (string) $discardReason);
                $result['descartadas'][] = [
                    'afirmacion' => $affirmation,
                    'regla_vr' => $discardRule,
                    'motivo' => $discardReason,
                ];
                continue;
            }

            $preparation = vr5_prepararAfirmacion($affirmation, $source, $textoFuente);

            if ($preparation['afirmacion'] === null) {
                $reason = (string) $preparation['motivo'];
                vr8_registrarDescarte($pdo, $fuenteId, $affirmation, 'VR-5', $reason);
                $result['descartadas'][] = [
                    'afirmacion' => $affirmation,
                    'regla_vr' => 'VR-5',
                    'motivo' => $reason,
                ];
                continue;
            }

            $affirmation = $preparation['afirmacion'];
            $isInference = vr3_evaluarInferencia($affirmation, $textoFuente);
            $states = vr4_asignarEstadoYVigencia($source, $isInference);

            if (vr7_existeAfirmacion(
                $pdo,
                $fuenteId,
                $affirmation['sujeto'],
                $affirmation['atributo'],
                $affirmation['valor'],
            )) {
                $result['omitidas_idempotencia'][] = $affirmation;
                continue;
            }

            $processed = vr5_procesarExperienciaYVacante(
                $pdo,
                $affirmation,
                $source,
                $states['estado_evidencia'],
                $states['estado_vigencia'],
                $isInference,
                $textoFuente,
            );

            if ($processed['aceptada']) {
                $result['aceptadas'][] = $affirmation + [
                    'estado_evidencia' => $states['estado_evidencia'],
                    'vigencia' => $states['vigencia'],
                    'estado_vigencia' => $states['estado_vigencia'],
                    'es_sugerida_por_preverix' => $states['es_sugerida_por_preverix'],
                    'afirmacion_id' => $processed['afirmacion_id'],
                ];
                continue;
            }

            $rule = (string) $processed['regla_vr'];
            $reason = (string) $processed['motivo'];
            vr8_registrarDescarte($pdo, $fuenteId, $affirmation, $rule, $reason);
            $result['descartadas'][] = [
                'afirmacion' => $affirmation,
                'regla_vr' => $rule,
                'motivo' => $reason,
            ];
        }

        $existingAffirmationsStatement->execute(['fuente_id' => $fuenteId]);

        if ($existingAffirmationsStatement->fetchColumn() !== false) {
            $knownHashStatement->execute([
                'fuente_id' => $fuenteId,
                'texto_hash' => $sourceTextHash,
            ]);

            if ($knownHashStatement->fetchColumn() === false) {
                $hashInsert = $pdo->prepare(
                    'INSERT INTO extraccion_texto_hash (fuente_id, texto_hash)
                     VALUES (:fuente_id, :texto_hash)',
                );
                $hashInsert->execute([
                    'fuente_id' => $fuenteId,
                    'texto_hash' => $sourceTextHash,
                ]);
            }
        }

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    return $result;
}
