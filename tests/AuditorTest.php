<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/auditor.php';

final class AuditorTest extends TestCase
{
    public function testCeldaSinEvidenciaEsVacio(): void
    {
        $estado = auditorClasificarCelda(true, []);

        $this->assertSame('Sin evidencia', $estado);
        $this->assertTrue(auditorEsVacio($estado));
    }

    public function testCeldaSoloSugeridaNoEstaCubierta(): void
    {
        $afirmaciones = [
            [
                'vigencia' => 'vigente',
                'estado_vigencia' => 'Vigente',
                'es_historico' => 0,
                'estado_evidencia' => 'Sugerido por PREVERIX',
            ],
        ];

        $estado = auditorClasificarCelda(true, $afirmaciones);

        $this->assertSame('Solo sugerida', $estado);
        $this->assertTrue(auditorEsVacio($estado));
    }

    public function testCeldaConEvidenciaDelClienteEstaCubierta(): void
    {
        $afirmaciones = [
            [
                'vigencia' => 'vigente',
                'estado_vigencia' => 'Vigente',
                'es_historico' => 0,
                'estado_evidencia' => 'Confirmado por el cliente',
            ],
        ];

        $estado = auditorClasificarCelda(true, $afirmaciones);

        $this->assertSame('Con evidencia del cliente', $estado);
        $this->assertFalse(auditorEsVacio($estado));
    }

    public function testTodasLasCeldasCubiertasMuestraFraseDeCierreTextual(): void
    {
        $this->assertSame(
            'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos',
            auditorFraseCierre(0),
        );
        $this->assertNull(auditorFraseCierre(1));
    }
}
