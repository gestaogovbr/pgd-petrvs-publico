<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs;

/**
 * Estado final de um Registro de Execução após edição (RN41-47).
 *
 * O payload sempre traz o estado final completo (Valor Atingido + Detalhamento),
 * simplificando a validação: o back-end valida o resultado, sem consultar o valor
 * anterior. As restrições (valor só no último registro, cumulativa/repetição,
 * registro que agrega informação) são verificadas no UpdateValidator/Policy.
 */
class RegistroExecucaoUpdateDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly string $registroId,
        public readonly ?float $valorAtingido,
        public readonly ?string $detalhamento,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId, string $entregaId, string $registroId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            registroId: $registroId,
            valorAtingido: isset($data['valor_atingido']) && $data['valor_atingido'] !== null ? (float) $data['valor_atingido'] : null,
            detalhamento: isset($data['detalhamento']) && $data['detalhamento'] !== '' ? (string) $data['detalhamento'] : null,
        );
    }

    public function temValorAtingido(): bool
    {
        return $this->valorAtingido !== null;
    }

    public function temDetalhamento(): bool
    {
        return $this->detalhamento !== null && trim($this->detalhamento) !== '';
    }
}
