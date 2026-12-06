<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/helpers.php';

$affirmations = [
    [
        'id' => 21,
        'cargo_id' => 1,
        'persona_id' => null,
        'sujeto' => 'Supply Chain Manager',
        'atributo' => 'homologacion',
        'version' => 1,
        'es_historico' => 1,
    ],
    [
        'id' => 31,
        'cargo_id' => 2,
        'persona_id' => null,
        'sujeto' => 'Supply Chain Manager',
        'atributo' => 'homologacion',
        'version' => 1,
        'es_historico' => 0,
    ],
    [
        'id' => 22,
        'cargo_id' => 1,
        'persona_id' => null,
        'sujeto' => 'Supply Chain Manager',
        'atributo' => 'homologacion',
        'version' => 2,
        'es_historico' => 0,
    ],
    [
        'id' => 41,
        'cargo_id' => 1,
        'persona_id' => 4,
        'sujeto' => 'Supply Chain Manager',
        'atributo' => 'homologacion',
        'version' => 1,
        'es_historico' => 0,
    ],
    [
        'id' => 51,
        'cargo_id' => 1,
        'persona_id' => null,
        'sujeto' => 'Contracts Superintendent',
        'atributo' => 'homologacion',
        'version' => 1,
        'es_historico' => 0,
    ],
    [
        'id' => 61,
        'cargo_id' => 1,
        'persona_id' => null,
        'sujeto' => 'Supply Chain Manager',
        'atributo' => 'gestion_contratos',
        'version' => 1,
        'es_historico' => 0,
    ],
];

$groups = groupAffirmationsByAttribute($affirmations);
$groupIds = array_map(
    static fn (array $group): array => array_column($group, 'id'),
    $groups,
);

if ($groupIds !== [[22, 21], [31], [41], [51], [61]]) {
    throw new RuntimeException('Affirmation groups should preserve first appearance and order versions newest first.');
}

echo "Affirmation grouping test passed.\n";
