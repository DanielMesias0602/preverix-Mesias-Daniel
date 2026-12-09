<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/plan_r01.php';

final class PlanR01Test extends TestCase
{
    private function crearPlanBase(): array
    {
        $hitos = ['registro', 'categoria', 'interlocutor', 'presentacion', 'evaluacion', 'cotizacion'];
        $pasos = [];

        foreach ($hitos as $indice => $hito) {
            $pasos[] = [
                'paso' => $indice + 1,
                'hito' => $hito,
                'accion' => 'Acción verificable para ' . $hito,
                'cargo_o_canal' => 'Portal oficial de proveedores',
                'pertinencia' => 'alta',
                'confianza' => 'media',
                'afirmaciones_citadas' => [1],
                'es_verificacion' => false,
                'simulado' => false,
            ];
        }

        return [
            'plan_r01' => $pasos,
            'vacios_que_limitan_el_plan' => ['Compras / Profesional'],
            'advertencia' => 'El plan no garantiza una solicitud de cotización.',
        ];
    }

    public function testPlanValidoEsAceptado(): void
    {
        $json = json_encode($this->crearPlanBase(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $plan = validarPlanR01($json);

        $this->assertCount(6, $plan['plan_r01']);
        $this->assertSame('El plan no garantiza una solicitud de cotización.', $plan['advertencia']);
    }

    public function testPlanConPasoSinCitaEsRechazado(): void
    {
        $plan = $this->crearPlanBase();
        $plan['plan_r01'][0]['afirmaciones_citadas'] = [];
        $json = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El paso 1 debe incluir afirmaciones_citadas como un array no vacío de IDs.');

        validarPlanR01($json);
    }

    public function testPlanQueMezclaPertinenciaYConfianzaEsRechazado(): void
    {
        $plan = $this->crearPlanBase();
        $plan['plan_r01'][0]['pertinencia'] = 'confianza alta';
        $json = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El paso 1 debe separar pertinencia y confianza; ambos campos aceptan alta, media o baja.');

        validarPlanR01($json);
    }
}
