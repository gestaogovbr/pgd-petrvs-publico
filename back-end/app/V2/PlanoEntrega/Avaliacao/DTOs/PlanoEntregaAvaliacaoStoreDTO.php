<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Avaliacao\DTOs;

use App\Models\TipoAvaliacaoNota;

/**
 * #2461 RN64/RN65: dados para registrar a avaliação de um Plano de Entregas
 * (nota + justificativa) pela chefia do nível hierárquico superior.
 */
class PlanoEntregaAvaliacaoStoreDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $avaliadorId,
        public readonly string $tipoAvaliacaoNotaId,
        public readonly ?string $justificativa,
        public readonly ?TipoAvaliacaoNota $nota = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $avaliadorId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            avaliadorId: $avaliadorId,
            tipoAvaliacaoNotaId: $data['tipo_avaliacao_nota_id'],
            justificativa: $data['justificativa'] ?? null,
        );
    }

    public function withNota(TipoAvaliacaoNota $nota): self
    {
        return new self(
            planoEntregaId: $this->planoEntregaId,
            avaliadorId: $this->avaliadorId,
            tipoAvaliacaoNotaId: $this->tipoAvaliacaoNotaId,
            justificativa: $this->justificativa,
            nota: $nota,
        );
    }

    /** @return array<string, mixed> */
    public function toPersistArray(): array
    {
        return [
            'data_avaliacao' => now()->format('Y-m-d H:i:s'),
            'nota' => $this->nota->nota,
            'justificativa' => $this->justificativa,
            'justificativas' => [],
            'avaliador_id' => $this->avaliadorId,
            'plano_entrega_id' => $this->planoEntregaId,
            'tipo_avaliacao_id' => $this->nota->tipo_avaliacao_id,
            'tipo_avaliacao_nota_id' => $this->tipoAvaliacaoNotaId,
        ];
    }
}
