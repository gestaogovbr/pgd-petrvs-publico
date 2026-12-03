<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo;

/**
 * #2495 RN16/RN45: tipos de vínculo de uma Entrega.
 *
 * - PLANEJAMENTO e CADEIA_VALOR reutilizam as tabelas existentes
 *   (planos_entregas_entregas_objetivos / _processos).
 * - ENTREGA_SUPERIOR e ENTREGA_SUBORDINADA são a mesma relação
 *   (planos_entregas_entregas_vinculos); a direção é derivada da hierarquia
 *   de unidades no momento da leitura.
 */
enum TipoVinculo: string
{
    case PLANEJAMENTO = 'PLANEJAMENTO';
    case CADEIA_VALOR = 'CADEIA_VALOR';
    case ENTREGA_SUPERIOR = 'ENTREGA_SUPERIOR';
    case ENTREGA_SUBORDINADA = 'ENTREGA_SUBORDINADA';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $t): string => $t->value, self::cases());
    }

    public function isEntrega(): bool
    {
        return $this === self::ENTREGA_SUPERIOR || $this === self::ENTREGA_SUBORDINADA;
    }
}
