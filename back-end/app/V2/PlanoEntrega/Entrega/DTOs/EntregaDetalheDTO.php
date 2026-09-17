<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

class EntregaDetalheDTO
{
    /**
     * @param array<int, array<string, mixed>> $etiquetas
     * @param array<int, array<string, mixed>> $participantes
     * @param array<int, array<string, mixed>> $contribuicoes
     */
    public function __construct(
        public readonly string $id,
        public readonly string $planoEntregaId,
        public readonly ?int $planoEntregaNumero,
        public readonly string $nome,
        public readonly ?string $descricao,
        public readonly ?string $descricaoMeta,
        public readonly ?string $dataInicio,
        public readonly ?string $dataFim,
        public readonly float $metaValor,
        public readonly float $valorAtingido,
        public readonly float $percentualAlcance,
        public readonly float $esforcoPlanejado,
        public readonly float $esforcoRealizado,
        public readonly bool $repeticaoAtiva,
        public readonly ?int $repeticaoValor,
        public readonly ?string $repeticaoUnidade,
        public readonly ?string $destinatario,
        public readonly ?string $unidadeSigla,
        public readonly array $etiquetas,
        public readonly bool $vinculoPlanejamento,
        public readonly bool $vinculoCadeiaValor,
        public readonly array $participantes,
        public readonly array $contribuicoes,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $percentualEsforco = $this->esforcoPlanejado > 0
            ? round($this->esforcoRealizado / $this->esforcoPlanejado * 100, 1)
            : 0.0;

        return [
            'id' => $this->id,
            'plano_entrega_id' => $this->planoEntregaId,
            'plano_entrega_numero' => $this->planoEntregaNumero,
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'descricao_meta' => $this->descricaoMeta,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'meta_valor' => $this->metaValor,
            'valor_atingido' => $this->valorAtingido,
            'percentual_alcance' => $this->percentualAlcance,
            'esforco_planejado' => $this->esforcoPlanejado,
            'esforco_realizado' => $this->esforcoRealizado,
            'esforco_realizado_percentual' => $percentualEsforco,
            'repeticao_ativa' => $this->repeticaoAtiva,
            'repeticao_valor' => $this->repeticaoValor,
            'repeticao_unidade' => $this->repeticaoUnidade,
            'destinatario' => $this->destinatario,
            'unidade_sigla' => $this->unidadeSigla,
            'etiquetas' => $this->etiquetas,
            'vinculo_planejamento' => $this->vinculoPlanejamento,
            'vinculo_cadeia_valor' => $this->vinculoCadeiaValor,
            'participantes' => $this->participantes,
            'contribuicoes' => $this->contribuicoes,
        ];
    }
}
