<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * #2676 RN06-RN11: filtros da modal de Registros de Execução Individuais —
 * Período do Plano de Trabalho (interseção com a vigência) e Participante.
 * Os filtros são opcionais e podem ser combinados.
 */
class RegistrosExecucaoIndividuaisQueryDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly ?string $participanteId = null,
        public readonly ?string $periodoInicio = null,
        public readonly ?string $periodoFim = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            participanteId: self::stringOuNulo($data['participante_id'] ?? null),
            periodoInicio: self::stringOuNulo($data['periodo_inicio'] ?? null),
            periodoFim: self::stringOuNulo($data['periodo_fim'] ?? null),
        );
    }

    private static function stringOuNulo(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }
}
