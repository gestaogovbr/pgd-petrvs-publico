<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs;

use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegistroExecucaoDominio;
use Carbon\Carbon;

/**
 * Estado final completo de um Registro de Execução editado. O valor vem por realizado_periodo OU por acumulado.
 */
class RegistroExecucaoUpdateDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly string $registroId,
        public readonly string $periodoInicio,
        public readonly string $periodoFim,
        public readonly ?float $realizadoPeriodo,
        public readonly ?float $acumulado,
        public readonly ?string $detalhamento,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId, string $registroId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            registroId: $registroId,
            periodoInicio: Carbon::parse($data['periodo_inicio'])->format(RegistroExecucaoDominio::DATA_FORMATO),
            periodoFim: Carbon::parse($data['periodo_fim'])->format(RegistroExecucaoDominio::DATA_FORMATO),
            realizadoPeriodo: isset($data['realizado_periodo']) ? (float) $data['realizado_periodo'] : null,
            acumulado: isset($data['acumulado']) ? (float) $data['acumulado'] : null,
            detalhamento: isset($data['detalhamento']) && $data['detalhamento'] !== '' ? (string) $data['detalhamento'] : null,
        );
    }
}
