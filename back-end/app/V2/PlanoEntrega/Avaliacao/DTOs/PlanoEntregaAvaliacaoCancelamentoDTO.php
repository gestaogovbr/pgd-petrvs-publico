<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Avaliacao\DTOs;

/**
 * #2498 RN63-68: dados para cancelar a avaliação de um Plano de Entregas
 * (justificativa + responsável) pelo Administrador Master.
 */
class PlanoEntregaAvaliacaoCancelamentoDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $usuarioId,
        public readonly string $justificativa,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $usuarioId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            usuarioId: $usuarioId,
            justificativa: $data['justificativa'],
        );
    }
}
