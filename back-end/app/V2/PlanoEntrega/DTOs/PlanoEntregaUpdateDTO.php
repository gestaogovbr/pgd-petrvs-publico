<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\DTOs;

class PlanoEntregaUpdateDTO
{
    /*
     * DECISÃO DE IMPLEMENTAÇÃO (reversível): a edição permite alterar a Unidade
     * Executora e o Regramento. O ciclo-de-vida.md (RN14-RN23) não proíbe essas
     * alterações — apenas a RN17 preserva o status. Caso o negócio decida torná-los
     * imutáveis, basta remover unidadeId/programaId deste DTO, do RequestValidator
     * e das validações do UpdateValidator, voltando a editar somente nome e datas.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $nome,
        public readonly string $unidadeId,
        public readonly string $programaId,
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
            unidadeId: $data['unidade_id'],
            programaId: $data['programa_id'],
            dataInicio: $data['data_inicio'],
            dataFim: $data['data_fim'],
            planejamentoId: $data['planejamento_id'] ?? null,
            cadeiaValorId: $data['cadeia_valor_id'] ?? null,
        );
    }

    /**
     * Campos persistíveis na edição. Não altera o status do plano (RN17).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'nome' => $this->nome,
            'unidade_id' => $this->unidadeId,
            'programa_id' => $this->programaId,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'planejamento_id' => $this->planejamentoId,
            'cadeia_valor_id' => $this->cadeiaValorId,
        ];
    }
}
