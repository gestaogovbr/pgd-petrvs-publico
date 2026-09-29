<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao;

/**
 * Cálculo do Alcance da Meta (RN26-28).
 *
 * Alcance da Meta = (Valor Atingido ÷ Meta) × 100.
 * Pode ultrapassar 100% quando o Valor Atingido superar a Meta (RN28).
 */
class AlcanceMetaPolicy
{
    private const PERCENTUAL_BASE = 100;

    private const CASAS_DECIMAIS = 1;

    public function calcular(float $valorAtingido, float $meta): float
    {
        if ($meta <= 0) {
            return 0.0;
        }

        return round($valorAtingido / $meta * self::PERCENTUAL_BASE, self::CASAS_DECIMAIS);
    }
}
