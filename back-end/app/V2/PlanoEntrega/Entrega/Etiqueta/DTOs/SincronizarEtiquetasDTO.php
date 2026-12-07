<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs;

/**
 * #2431 RN41: conjunto final de etiquetas selecionadas para a Entrega.
 *
 * Representa o estado desejado (lista completa de etiquetas). O service substitui as
 * etiquetas da entrega por este conjunto e incorpora ao catálogo da unidade as que
 * ainda não existirem (deduplicação por key).
 */
class SincronizarEtiquetasDTO
{
    /** @param list<EtiquetaDTO> $etiquetas */
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly array $etiquetas,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId): self
    {
        /** @var array<int, mixed> $itens */
        $itens = is_array($data['etiquetas'] ?? null) ? $data['etiquetas'] : [];

        $etiquetas = collect($itens)
            ->filter(static fn ($item): bool => is_array($item))
            ->map(static fn (array $item): EtiquetaDTO => EtiquetaDTO::fromArray($item))
            ->reject(static fn (EtiquetaDTO $dto): bool => $dto->key === '')
            ->unique(static fn (EtiquetaDTO $dto): string => $dto->key)
            ->values()
            ->all();

        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            etiquetas: $etiquetas,
        );
    }

    /** @return list<array<string, mixed>> */
    public function toModelArray(): array
    {
        return collect($this->etiquetas)
            ->map(static fn (EtiquetaDTO $e): array => $e->toArray())
            ->all();
    }
}
