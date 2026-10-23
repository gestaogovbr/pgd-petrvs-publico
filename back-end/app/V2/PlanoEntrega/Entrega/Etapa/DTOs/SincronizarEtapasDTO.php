<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etapa\DTOs;

/**
 * #2431 RN42-44: conjunto final de Etapas da Entrega (to-do list completo).
 *
 * O service substitui as etapas da entrega por este conjunto, preservando a ordem
 * informada (RN43 — reordenação) e deduplicando por id.
 */
class SincronizarEtapasDTO
{
    /** @param list<EtapaDTO> $etapas */
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly array $etapas,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId): self
    {
        /** @var array<int, mixed> $itens */
        $itens = is_array($data['etapas'] ?? null) ? $data['etapas'] : [];

        $etapas = collect($itens)
            ->filter(static fn ($item): bool => is_array($item))
            ->map(static fn (array $item): EtapaDTO => EtapaDTO::fromArray($item))
            ->reject(static fn (EtapaDTO $dto): bool => $dto->texto === '')
            ->unique(static fn (EtapaDTO $dto): string => $dto->id)
            ->values()
            ->all();

        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            etapas: $etapas,
        );
    }

    /** @return list<array<string, mixed>> */
    public function toModelArray(): array
    {
        return collect($this->etapas)
            ->map(static fn (EtapaDTO $e): array => $e->toArray())
            ->all();
    }
}
