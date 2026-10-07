<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs;

use Carbon\Carbon;

/**
 * Dados para inclusão de um Registro de Execução (RN12-32).
 *
 * O Valor Atingido é obrigatório (o front pré-preenche com o valor corrente). O
 * Detalhamento é opcional; sem Detalhamento, o Valor Atingido deve diferir do valor
 * de referência — regra verificada no StoreValidator (RN14/RN31).
 */
class RegistroExecucaoStoreDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly float $valorAtingido,
        public readonly string $dataReferencia,
        public readonly ?string $detalhamento,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            valorAtingido: (float) $data['valor_atingido'],
            dataReferencia: Carbon::parse($data['data_referencia'])->format('Y-m-d'),
            detalhamento: isset($data['detalhamento']) && $data['detalhamento'] !== ''
                ? (string) $data['detalhamento']
                : null,
        );
    }

    public function temDetalhamento(): bool
    {
        return $this->detalhamento !== null && trim($this->detalhamento) !== '';
    }
}
