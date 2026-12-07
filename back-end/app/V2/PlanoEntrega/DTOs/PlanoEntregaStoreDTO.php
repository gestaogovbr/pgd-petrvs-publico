<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\DTOs;

class PlanoEntregaStoreDTO
{
    public function __construct(
        public readonly string $nome,
        public readonly string $unidadeId,
        public readonly string $programaId,
        public readonly string $dataInicio,
        public readonly string $dataFim,
        public readonly string $criacaoUsuarioId,
        public readonly ?string $planejamentoId = null,
        public readonly ?string $cadeiaValorId = null,
        public readonly ?string $cloneDe = null,
    ) {}

    /** #2498 RN81-90: indica que este store é uma clonagem de um PE de origem. */
    public function isClone(): bool
    {
        return $this->cloneDe !== null;
    }

    public static function fromArray(array $data, string $criacaoUsuarioId): self
    {
        return new self(
            nome: $data['nome'],
            unidadeId: $data['unidade_id'],
            programaId: $data['programa_id'],
            dataInicio: $data['data_inicio'],
            dataFim: $data['data_fim'],
            criacaoUsuarioId: $criacaoUsuarioId,
            planejamentoId: $data['planejamento_id'] ?? null,
            cadeiaValorId: $data['cadeia_valor_id'] ?? null,
            cloneDe: $data['clone_de'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'nome' => $this->nome,
            'unidade_id' => $this->unidadeId,
            'programa_id' => $this->programaId,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'criacao_usuario_id' => $this->criacaoUsuarioId,
            'planejamento_id' => $this->planejamentoId,
            'cadeia_valor_id' => $this->cadeiaValorId,
            // A versão da tela é definida pelo backend (v2), como criacao_usuario_id.
            'versao_tela' => 2,
        ];
    }
}
