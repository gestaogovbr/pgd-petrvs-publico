<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo\DTOs;

use App\V2\PlanoEntrega\Entrega\Vinculo\TipoVinculo;

/**
 * #2495 RN10/RN11/RN20/RN56: payload de sincronização dos vínculos de uma seção.
 *
 * Representa o estado final desejado daquela seção (lista completa de IDs de
 * elementos). O service calcula o diff: inclui os novos, remove (soft-delete) os
 * que saíram. Assim o "Salvar Alterações" persiste inclusões e remoções de uma vez.
 */
class SincronizarVinculosDTO
{
    /** @param list<string> $elementoIds */
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly TipoVinculo $tipo,
        public readonly array $elementoIds,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId, TipoVinculo $tipo): self
    {
        /** @var array<int, mixed> $ids */
        $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];

        $elementoIds = array_values(array_unique(array_map(
            static fn (mixed $id): string => (string) $id,
            $ids,
        )));

        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            tipo: $tipo,
            elementoIds: $elementoIds,
        );
    }
}
