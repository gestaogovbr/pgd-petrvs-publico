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
     *
     * #2461 RN22/RN27: o bloco Informações Gerais (modo Edição) trata apenas Unidade,
     * Regramento, Nome e Vigência; os vínculos planejamento_id e cadeia_valor_id NÃO são
     * expostos na tela. Como a RN27 salva somente as informações alteradas, o update é
     * PARCIAL: esses vínculos só entram em toArray() quando efetivamente vieram no request.
     * Assim, uma edição de nome/datas não zera vínculos existentes.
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
        public readonly bool $planejamentoInformado = false,
        public readonly bool $cadeiaValorInformada = false,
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
            planejamentoInformado: array_key_exists('planejamento_id', $data),
            cadeiaValorInformada: array_key_exists('cadeia_valor_id', $data),
        );
    }

    /**
     * Campos persistíveis na edição. Não altera o status do plano (RN17).
     *
     * #2461 RN27: só as informações alteradas são salvas — os vínculos só são incluídos
     * quando informados no request, para não sobrescrever com null valores já existentes
     * que a UI de edição não expõe.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $dados = [
            'nome' => $this->nome,
            'unidade_id' => $this->unidadeId,
            'programa_id' => $this->programaId,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
        ];

        if ($this->planejamentoInformado) {
            $dados['planejamento_id'] = $this->planejamentoId;
        }

        if ($this->cadeiaValorInformada) {
            $dados['cadeia_valor_id'] = $this->cadeiaValorId;
        }

        return $dados;
    }
}
