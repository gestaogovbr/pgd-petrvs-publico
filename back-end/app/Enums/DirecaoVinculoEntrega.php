<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * #2495: direção hierárquica persistida na tabela planos_entregas_entregas_vinculos.
 *
 * - SUPERIOR: a entrega vinculada (entrega_vinculada_id) pertence a unidade
 *   hierarquicamente superior à unidade da entrega dona (entrega_id);
 * - SUBORDINADA: a entrega vinculada pertence a unidade subordinada;
 * - MESMA_UNIDADE: a entrega vinculada pertence à própria unidade da dona
 *   (legítimo pelo modal; não é nem superior nem subordinada);
 * - INDEFINIDA: unidades sem relação formal de hierarquia entre si (ou dados
 *   legados que não permitem derivar).
 */
enum DirecaoVinculoEntrega: string
{
    case SUPERIOR = 'SUPERIOR';
    case SUBORDINADA = 'SUBORDINADA';
    case MESMA_UNIDADE = 'MESMA_UNIDADE';
    case INDEFINIDA = 'INDEFINIDA';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
