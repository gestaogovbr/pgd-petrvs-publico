<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\DTOs;

class PlanoEntregaUpdateDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $nome,
        public readonly string $dataInicio,
        public readonly string $dataFim,
        public readonly ?string $planejamentoId = null,
        public readonly ?string $cadeiaValorId = null,
    ) {}

    public static function fromArray(array $data, string $id): self
    {
        return new self(
            id: $id,
            nome: $data['nome'],
            dataInicio: $data['data_inicio'],
            dataFim: $data['data_fim'],
            planejamentoId: $data['planejamento_id'] ?? null,
            cadeiaValorId: $data['cadeia_valor_id'] ?? null,
        );
    }

    /**
     * Campos persistíveis na edição. Não altera unidade executora, regramento
     * nem status do plano (RN17).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'nome' => $this->nome,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'planejamento_id' => $this->planejamentoId,
            'cadeia_valor_id' => $this->cadeiaValorId,
        ];
    }
}
