<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * #2431 RN39/RN40: definição (ou remoção) do Ponto Focal de uma entrega.
 * O Ponto Focal é opcional — pontoFocalId nulo remove a designação.
 */
class DefinirPontoFocalDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly ?string $pontoFocalId,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId): self
    {
        $pontoFocalId = $data['ponto_focal_id'] ?? null;

        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            pontoFocalId: $pontoFocalId !== '' ? $pontoFocalId : null,
        );
    }
}
