<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * Esforço planejado/realizado de uma Entrega, em horas, pela fórmula canônica
 * do PGD ({@see \App\V2\PlanoTrabalho\Esforco\EsforcoPlanoTrabalhoSqlSupport}).
 */
class EsforcosEntregaDTO
{
    public function __construct(
        public readonly float $planejado,
        public readonly float $realizado,
    ) {}
}
