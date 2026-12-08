<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/verificador.php';

function expectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

function makeAffirmation(
    string $subjectType,
    string $subject,
    string $attribute,
    string $value,
    string $literal,
): array {
    return [
        'sujeto_tipo' => $subjectType,
        'sujeto' => $subject,
        'atributo' => $attribute,
        'valor' => $value,
        'texto_literal' => $literal,
        'idioma' => 'es',
        'traduccion_es' => null,
        'es_inferencia' => false,
        'es_vacante' => false,
    ];
}

$pdo = getPDO();
$pdo->beginTransaction();
$failures = [];

$tests = [
    'VR-7 normalizes source text to trimmed single spaces' => static function (): void {
        expectSame(
            'Texto de prueba normalizado',
            vr7_normalizarTextoFuente(" \tTexto  de\n prueba   normalizado\r\n"),
            'The source text should be trimmed and whitespace should collapse to single spaces.',
        );
    },
    'normalizes reversed person-cargo link values before processing' => static function () use ($pdo): void {
        $nonce = bin2hex(random_bytes(5));
        $person = "DEMO Prueba {$nonce}";
        $title = "Jefa de Compras {$nonce}";
        $literal = "{$person} ocupa el cargo {$title} en Minera Las Bambas.";
        $result = procesarExtraccion($pdo, 7, $literal, [
            'afirmaciones' => [
                makeAffirmation('persona', $title, 'vinculo', $person, $literal),
            ],
            'instrucciones_detectadas' => [],
        ]);

        expectSame(1, count($result['aceptadas']), 'The reversed vínculo should be accepted.');
        expectSame($person, $result['aceptadas'][0]['sujeto'], 'The person should become sujeto.');
        expectSame($title, $result['aceptadas'][0]['valor'], 'The cargo title should remain in valor.');

        $statement = $pdo->prepare(
            'SELECT c.titulo_original, p.identificador, v.id
             FROM afirmacion a
             JOIN cargo c ON c.id = a.cargo_id
             JOIN persona p ON p.id = a.persona_id
             JOIN vinculo v ON v.cargo_id = c.id AND v.persona_id = p.id
             WHERE a.id = :id',
        );
        $statement->execute(['id' => $result['aceptadas'][0]['afirmacion_id']]);
        $storedLink = $statement->fetch(PDO::FETCH_ASSOC);

        expectSame($title, $storedLink['titulo_original'] ?? null, 'The cargo should be stored from valor.');
        if (!str_starts_with((string) ($storedLink['identificador'] ?? ''), 'DEMO-F-7-')) {
            throw new RuntimeException('The linked person should be created for the source.');
        }
    },
    'person title creates its missing cargo and vínculo' => static function () use ($pdo): void {
        $nonce = bin2hex(random_bytes(5));
        $person = "DEMO Titular {$nonce}";
        $title = "Gerente de Operaciones {$nonce}";
        $literal = "{$person} ocupa el cargo {$title} en Minera Las Bambas.";
        $result = procesarExtraccion($pdo, 7, $literal, [
            'afirmaciones' => [
                makeAffirmation('persona', $person, 'titulo', $title, $literal),
            ],
            'instrucciones_detectadas' => [],
        ]);

        expectSame(1, count($result['aceptadas']), 'The person title should be accepted.');
        $statement = $pdo->prepare(
            'SELECT a.cargo_id, a.persona_id, c.titulo_original, v.id AS vinculo_id
             FROM afirmacion a
             JOIN cargo c ON c.id = a.cargo_id
             JOIN persona p ON p.id = a.persona_id
             JOIN vinculo v ON v.cargo_id = c.id AND v.persona_id = p.id
             WHERE a.id = :id',
        );
        $statement->execute(['id' => $result['aceptadas'][0]['afirmacion_id']]);
        $storedTitle = $statement->fetch(PDO::FETCH_ASSOC);

        expectSame($title, $storedTitle['titulo_original'] ?? null, 'The title should create its cargo.');
        if (!isset($storedTitle['cargo_id'], $storedTitle['persona_id'], $storedTitle['vinculo_id'])) {
            throw new RuntimeException('The accepted person title should persist cargo, person, and vínculo.');
        }
    },
    'professional declarations store only person titles and experience' => static function () use ($pdo): void {
        $nonce = bin2hex(random_bytes(5));
        $person = "DEMO Profesional {$nonce}";
        $title = "Senior Contracts Specialist {$nonce}";
        $otherTitle = "Jefe de Proyecto {$nonce}";
        $experience = "compras de bienes {$nonce}";
        $titleLiteral = "{$person} ocupa el cargo {$title}.";
        $experienceLiteral = "{$person} tiene experiencia en {$experience}.";
        $cargoLiteral = "{$otherTitle} es un cargo.";
        $linkLiteral = "{$person} se vincula con {$title}.";
        $sourceText = implode(' ', [$titleLiteral, $experienceLiteral, $cargoLiteral, $linkLiteral]);
        $titleAffirmation = makeAffirmation('persona', $person, 'titulo', $title, $titleLiteral);
        $titleAffirmation['idioma'] = 'en';
        $titleAffirmation['traduccion_es'] = "Especialista Senior {$nonce}";

        $result = procesarExtraccion($pdo, 8, $sourceText, [
            'afirmaciones' => [
                $titleAffirmation,
                makeAffirmation('persona', $person, 'experiencia', $experience, $experienceLiteral),
                makeAffirmation('cargo', $otherTitle, 'titulo', $otherTitle, $cargoLiteral),
                makeAffirmation('persona', $person, 'vinculo', $title, $linkLiteral),
            ],
            'instrucciones_detectadas' => [],
        ]);

        expectSame(2, count($result['aceptadas']), 'Only the professional title and experience should be accepted.');
        expectSame(2, count($result['descartadas']), 'Cargo and vínculo claims should be rejected for a professional declaration.');

        $statement = $pdo->prepare(
            'SELECT p.id, p.titulo_original, p.idioma_titulo, p.traduccion_es
             FROM afirmacion a
             JOIN persona p ON p.id = a.persona_id
             WHERE a.fuente_id = :fuente_id
               AND a.sujeto = :sujeto
               AND a.atributo = :atributo',
        );
        $statement->execute([
            'fuente_id' => 8,
            'sujeto' => $person,
            'atributo' => 'titulo',
        ]);
        $storedPerson = $statement->fetch(PDO::FETCH_ASSOC);
        expectSame($title, $storedPerson['titulo_original'] ?? null, 'The title should be stored on the person.');
        expectSame('en', $storedPerson['idioma_titulo'] ?? null, 'The original title language should be preserved.');
        expectSame(
            $titleAffirmation['traduccion_es'],
            $storedPerson['traduccion_es'] ?? null,
            'The translated title should be stored on the person.',
        );

        $personId = (int) $storedPerson['id'];
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM afirmacion
             WHERE fuente_id = :fuente_id AND persona_id = :persona_id AND cargo_id IS NOT NULL',
        );
        $statement->execute(['fuente_id' => 8, 'persona_id' => $personId]);
        expectSame(0, (int) $statement->fetchColumn(), 'Professional affirmations must not reference cargo rows.');

        $statement = $pdo->prepare('SELECT COUNT(*) FROM cargo WHERE titulo_original IN (:title, :other_title)');
        $statement->execute(['title' => $title, 'other_title' => $otherTitle]);
        expectSame(0, (int) $statement->fetchColumn(), 'Professional declarations must not create cargo rows.');

        $statement = $pdo->prepare('SELECT COUNT(*) FROM vinculo WHERE persona_id = :persona_id');
        $statement->execute(['persona_id' => $personId]);
        expectSame(0, (int) $statement->fetchColumn(), 'Professional declarations must not create vínculo rows.');
    },
    'VR-7 matches normalized subject and value prefixes' => static function () use ($pdo): void {
        $nonce = bin2hex(random_bytes(5));
        $subject = "Almacenes e Inventarios {$nonce}";
        $literal = "{$subject} tiene sede mina.";
        $result = procesarExtraccion($pdo, 7, $literal, [
            'afirmaciones' => [
                makeAffirmation('persona', $subject, 'sede', 'sede mina', $literal),
            ],
            'instrucciones_detectadas' => [],
        ]);
        expectSame(1, count($result['aceptadas']), 'The original affirmation should be stored for the comparison.');

        expectSame(
            true,
            vr7_existeAfirmacion(
                $pdo,
                7,
                "El área de {$subject}",
                'sede',
                'mina',
            ),
            'Article and descriptor variations should match the existing E1 affirmation.',
        );
    },
    'VR-7 skips every proposal when the same source text is repeated' => static function () use ($pdo): void {
        $nonce = bin2hex(random_bytes(5));
        $person = "DEMO Perfil {$nonce}";
        $literal = "{$person} declaró experiencia en compras de bienes y utiliza el canal portal interno.";
        $firstRun = procesarExtraccion($pdo, 7, $literal, [
            'afirmaciones' => [
                makeAffirmation('persona', $person, 'experiencia', 'compras de bienes', $literal),
            ],
            'instrucciones_detectadas' => [],
        ]);
        expectSame(1, count($firstRun['aceptadas']), 'The initial source-text extraction should be accepted.');

        $countsBeforeReplay = $pdo->query(
            'SELECT
                (SELECT COUNT(*) FROM afirmacion WHERE fuente_id = 7) AS afirmaciones,
                (SELECT COUNT(*) FROM cargo) AS cargos,
                (SELECT COUNT(*) FROM persona) AS personas',
        )->fetch(PDO::FETCH_ASSOC);
        $repeatedSourceText = " \t" . str_replace(' ', " \n ", $literal) . "\r\n ";
        $repeatedRun = procesarExtraccion($pdo, 7, $repeatedSourceText, [
            'afirmaciones' => [
                makeAffirmation('persona', $person, 'experiencia', 'compras de bienes', $literal),
                makeAffirmation('persona', $person, 'canal', 'portal interno', $literal),
            ],
            'instrucciones_detectadas' => [],
        ]);

        expectSame(0, count($repeatedRun['aceptadas']), 'A repeated source text must not create new affirmations.');
        expectSame(2, count($repeatedRun['omitidas_idempotencia']), 'Every proposal, including one with a new attribute, should be omitted.');
        expectSame(
            $countsBeforeReplay,
            $pdo->query(
                'SELECT
                    (SELECT COUNT(*) FROM afirmacion WHERE fuente_id = 7) AS afirmaciones,
                    (SELECT COUNT(*) FROM cargo) AS cargos,
                    (SELECT COUNT(*) FROM persona) AS personas',
            )->fetch(PDO::FETCH_ASSOC),
            'A repeated source text must not create assertions, cargos, or personas.',
        );
    },
];

try {
    foreach ($tests as $name => $test) {
        try {
            $test();
            echo "PASS: {$name}\n";
        } catch (Throwable $exception) {
            $failures[] = "{$name}: {$exception->getMessage()}";
            echo "FAIL: {$name}: {$exception->getMessage()}\n";
        }
    }
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

if ($failures !== []) {
    exit(1);
}
