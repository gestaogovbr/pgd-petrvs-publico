<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * #2461 RN43/RN44: linha da tabela de Entregas do Plano (Tela Específica).
 * Consolida os dados de cada entrega no mesmo padrão do Resumo Executivo.
 */
class EntregaLinhaResumoDTO
{
    /**
     * @param array<int, array{nome: string}> $participantes
     * @param array<int, array<string, mixed>> $etiquetas etiquetas da entrega (key/icon/color/value)
     */
    public function __construct(
        public readonly string $id,
        public readonly string $nome,
        public readonly ?string $descricao,
        public readonly ?string $dataInicio,
        public readonly ?string $dataFim,
        public readonly string $tipoMeta,
        public readonly float $metaValor,
        public readonly float $progressoInicio,
        public readonly float $valorAtingido,
        public readonly float $esforcoPlanejado,
        public readonly float $esforcoRealizado,
        public readonly bool $repeticaoAtiva,
        public readonly bool $vinculoPlanejamento,
        public readonly bool $vinculoCadeiaValor,
        public readonly bool $vinculoEntregaSuperior,
        public readonly bool $vinculoEntregaSubordinada,
        public readonly ?string $pontoFocalNome,
        public readonly string $situacao,
        public readonly string $situacaoLabel,
        public readonly ?string $situacaoComplementar,
        public readonly array $participantes,
        public readonly array $etiquetas,
        /** Início do próximo ciclo de repetição (Y-m-d) ou null. */
        public readonly ?string $proximaRepeticao,
        /** Hoje já no último ciclo de repetição. */
        public readonly bool $ultimaRepeticao,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'tipo_meta' => $this->tipoMeta,
            'meta_valor' => $this->metaValor,
            'progresso_inicio' => $this->progressoInicio,
            'valor_atingido' => $this->valorAtingido,
            'esforco_planejado' => $this->esforcoPlanejado,
            'esforco_realizado' => $this->esforcoRealizado,
            'repeticao_ativa' => $this->repeticaoAtiva,
            'vinculo_planejamento' => $this->vinculoPlanejamento,
            'vinculo_cadeia_valor' => $this->vinculoCadeiaValor,
            'vinculo_entrega_superior' => $this->vinculoEntregaSuperior,
            'vinculo_entrega_subordinada' => $this->vinculoEntregaSubordinada,
            'ponto_focal_nome' => $this->pontoFocalNome,
            'situacao' => $this->situacao,
            'situacao_label' => $this->situacaoLabel,
            'situacao_complementar' => $this->situacaoComplementar,
            'participantes' => $this->participantes,
            'etiquetas' => $this->etiquetas,
            'proxima_repeticao' => $this->proximaRepeticao,
            'ultima_repeticao' => $this->ultimaRepeticao,
        ];
    }
}
