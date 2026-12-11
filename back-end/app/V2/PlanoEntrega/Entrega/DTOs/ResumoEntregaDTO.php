<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * Resumo escalar de uma entrega do Plano de Entregas: esforços agregados dos
 * Planos de Trabalho vinculados e flags de vínculo (planejamento/cadeia de valor),
 * obtidos em uma única consulta.
 */
class ResumoEntregaDTO
{
    public function __construct(
        public readonly float $esforcoPlanejado,
        public readonly float $esforcoRealizado,
        public readonly bool $vinculoPlanejamento,
        public readonly bool $vinculoCadeiaValor,
    ) {}
}
