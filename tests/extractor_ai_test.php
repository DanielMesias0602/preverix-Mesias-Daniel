<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/extractor_ai.php';

function expectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

$failures = [];
$tests = [
    'selects Groq without requiring Gemini configuration' => static function (): void {
        $configuration = extractorConfiguracionProveedor([
            'GEMINI_API_KEY' => '',
            'GROQ_API_KEY' => 'test-key-not-sent',
            'GROQ_MODEL' => 'openai/gpt-oss-20b',
        ]);

        expectSame('groq', $configuration['provider'], 'Groq should be the selected provider.');
        expectSame('openai/gpt-oss-20b', $configuration['model'], 'The configured Groq model should be used.');
    },
    'does not accept the Groq API key placeholder' => static function (): void {
        try {
            extractorConfiguracionProveedor([
                'GEMINI_API_KEY' => 'gemini-key-must-not-be-used',
                'GROQ_API_KEY' => 'PEGA_TU_CLAVE_AQUI',
                'GROQ_MODEL' => 'openai/gpt-oss-20b',
            ]);
        } catch (RuntimeException $exception) {
            expectSame(
                true,
                str_contains($exception->getMessage(), 'GROQ_API_KEY'),
                'The configuration error should identify GROQ_API_KEY.',
            );
            return;
        }

        throw new RuntimeException('The placeholder must not be sent to a provider.');
    },
    'uses Groq strict schema response mode' => static function (): void {
        $payload = extractorConstruirPayloadGroq(
            'llama-3.3-70b-versatile',
            'Extractor prompt',
            'Source text',
        );

        expectSame('llama-3.3-70b-versatile', $payload['model'], 'The configured Groq model should be used.');
        expectSame(0, $payload['temperature'], 'Groq extraction should use temperature zero.');
        expectSame(
            8192,
            $payload['max_completion_tokens'],
            'Groq should allow enough output tokens for the complete structured extraction.',
        );
        expectSame(
            'json_schema',
            $payload['response_format']['type'],
            'Groq should enforce the extraction JSON schema.',
        );
        expectSame(true, $payload['response_format']['json_schema']['strict'], 'Strict mode should be enabled.');
        expectSame(
            ['afirmaciones', 'instrucciones_detectadas'],
            $payload['response_format']['json_schema']['schema']['required'],
            'The mandatory root fields should remain unchanged.',
        );
        expectSame(
            [
                'sujeto_tipo',
                'sujeto',
                'atributo',
                'valor',
                'texto_literal',
                'idioma',
                'traduccion_es',
                'es_inferencia',
                'es_vacante',
            ],
            array_keys(
                $payload['response_format']['json_schema']['schema']['properties']
                    ['afirmaciones']['items']['properties'],
            ),
            'Each affirmation should retain the nine mandatory fields.',
        );
        expectSame(
            'Extractor prompt',
            $payload['messages'][0]['content'],
            'The existing extraction prompt should remain the system message.',
        );
    },
    'recognizes Groq JSON validation failures for one targeted retry' => static function (): void {
        expectSame(
            true,
            extractorEsErrorValidacionJson([
                'ok' => false,
                'status' => 422,
                'error' => "Failed to validate JSON. Please adjust your prompt. See 'failed_generation' for more details.",
            ]),
            'The Groq generation validation failure should be retryable.',
        );
        expectSame(
            false,
            extractorEsErrorValidacionJson([
                'ok' => false,
                'status' => 401,
                'error' => 'Invalid API key.',
            ]),
            'Authentication errors must not be retried as JSON failures.',
        );
    },
    'includes bounded provider generation diagnostics in errors' => static function (): void {
        $message = extractorFormatearErrorHttp([
            'error' => [
                'message' => 'Failed to generate JSON.',
                'type' => 'invalid_request_error',
                'code' => 'json_validate_failed',
                'failed_generation' => str_repeat('x', 400),
            ],
        ], 422);

        expectSame(true, str_contains($message, 'HTTP 422'), 'The provider HTTP status should be visible.');
        expectSame(true, str_contains($message, 'json_validate_failed'), 'The provider error code should be visible.');
        expectSame(true, str_contains($message, str_repeat('x', 240)), 'A bounded failed_generation preview should be visible.');
        expectSame(false, str_contains($message, str_repeat('x', 241)), 'The failed_generation preview should be bounded.');
    },
];

foreach ($tests as $name => $test) {
    try {
        $test();
        echo "PASS: {$name}\n";
    } catch (Throwable $exception) {
        $failures[] = "{$name}: {$exception->getMessage()}";
        echo "FAIL: {$name}: {$exception->getMessage()}\n";
    }
}

if ($failures !== []) {
    exit(1);
}
