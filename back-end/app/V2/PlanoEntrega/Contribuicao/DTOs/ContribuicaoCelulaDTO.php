<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\DTOs;

/**
 * Célula da matriz de contribuições (percentual de um participante numa entrega).
 */
class ContribuicaoCelulaDTO
{
    public function __construct(
        public readonly string $planoEntregaEntregaId,
        public readonly string $usuarioId,
        public readonly float $percentual,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            planoEntregaEntregaId: (string) $data['plano_entrega_entrega_id'],
            usuarioId: (string) $data['usuario_id'],
            percentual: (float) $data['percentual'],
        );
    }

    /** RN15: célula sem percentual (<= 0) não é persistida. */
    public function temContribuicao(): bool
    {
        return $this->percentual > 0;
    }

    /** @return array{plano_entrega_entrega_id: string, usuario_id: string, percentual: float} */
    public function toRow(): array
    {
        return [
            'plano_entrega_entrega_id' => $this->planoEntregaEntregaId,
            'usuario_id' => $this->usuarioId,
            'percentual' => $this->percentual,
        ];
    }
}
