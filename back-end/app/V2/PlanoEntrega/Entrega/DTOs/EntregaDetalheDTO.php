<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

use App\Models\PlanoEntregaEntrega;

class EntregaDetalheDTO
{
    /**
     * @param array<int, array<string, mixed>> $etiquetas
     * @param array<int, array<string, mixed>> $participantes
     * @param array<int, array<string, mixed>> $contribuicoes
     */
    public function __construct(
        public readonly string $id,
        public readonly int $numero,
        public readonly string $planoEntregaId,
        public readonly ?int $planoEntregaNumero,
        public readonly int $planoVersaoTela,
        public readonly string $nome,
        public readonly ?string $descricao,
        public readonly ?string $descricaoMeta,
        public readonly ?string $dataInicio,
        public readonly ?string $dataFim,
        public readonly string $tipoMeta,
        public readonly float $metaValor,
        public readonly float $progressoInicio,
        public readonly float $valorAtingido,
        public readonly float $esforcoPlanejado,
        public readonly float $esforcoRealizado,
        public readonly bool $repeticaoAtiva,
        public readonly ?int $repeticaoValor,
        public readonly ?string $repeticaoUnidade,
        public readonly bool $iniciarAutomaticamente,
        public readonly ?string $destinatario,
        public readonly ?string $unidadeId,
        public readonly ?string $unidadeSigla,
        public readonly ?string $unidadeNome,
        public readonly ?string $pontoFocalId,
        public readonly ?string $pontoFocalNome,
        public readonly string $situacao,
        public readonly string $situacaoLabel,
        public readonly ?string $situacaoComplementar,
        public readonly array $etiquetas,
        public readonly bool $vinculoPlanejamento,
        public readonly bool $vinculoCadeiaValor,
        public readonly array $participantes,
        public readonly array $contribuicoes,
        public readonly array $historico,
        public readonly bool $podeGerir = false,
        public readonly bool $podeGerirRegistroExecucao = false,
    ) {}

    /**
     * Monta o DTO a partir do model da entrega (com relações unidade/planoEntrega),
     * do resumo escalar (esforços + vínculos) e das listas calculadas no repositório.
     *
     * @param array<int, array<string, mixed>> $participantes
     * @param array<int, array<string, mixed>> $contribuicoes
     */
    public static function fromEntrega(
        PlanoEntregaEntrega $entrega,
        ResumoEntregaDTO $resumo,
        array $participantes,
        array $contribuicoes,
        ?string $situacaoComplementar = null,
        array $historico = [],
        bool $podeGerir = false,
        bool $podeGerirRegistroExecucao = false,
    ): self {
        $meta = (array) ($entrega->meta ?? []);
        $realizado = (array) ($entrega->realizado ?? []);
        $progressoInicioJson = (array) ($entrega->progresso_inicio ?? []);

        // RN24-A/B: tipo da meta vem do catálogo (tipo_indicador), restrito a
        // QUANTIDADE/PORCENTAGEM no fluxo v2; QUANTIDADE é o padrão (entregas legadas).
        $tipoIndicador = $entrega->entrega?->tipo_indicador === 'PORCENTAGEM' ? 'PORCENTAGEM' : 'QUANTIDADE';
        $chave = $tipoIndicador === 'PORCENTAGEM' ? 'porcentagem' : 'quantitativo';

        $metaValor = (float) ($meta[$chave] ?? $meta['quantitativo'] ?? $meta['porcentagem'] ?? 0);
        $valorAtingido = (float) ($realizado[$chave] ?? $realizado['quantitativo'] ?? $realizado['porcentagem'] ?? 0);
        $progressoInicio = (float) ($progressoInicioJson[$chave] ?? $progressoInicioJson['quantitativo'] ?? $progressoInicioJson['porcentagem'] ?? 0);

        return new self(
            id: $entrega->id,
            numero: (int) $entrega->numero,
            planoEntregaId: $entrega->plano_entrega_id,
            planoEntregaNumero: $entrega->planoEntrega?->numero !== null ? (int) $entrega->planoEntrega->numero : null,
            planoVersaoTela: (int) $entrega->planoEntrega?->versao_tela,
            nome: $entrega->descricao ?? '',
            descricao: $entrega->descricao_entrega,
            descricaoMeta: $entrega->descricao_meta,
            dataInicio: $entrega->data_inicio,
            dataFim: $entrega->data_fim,
            tipoMeta: $tipoIndicador,
            metaValor: $metaValor,
            progressoInicio: $progressoInicio,
            valorAtingido: $valorAtingido,
            esforcoPlanejado: round($resumo->esforcoPlanejado, 1),
            esforcoRealizado: round($resumo->esforcoRealizado, 1),
            repeticaoAtiva: (bool) $entrega->repeticao_ativa,
            repeticaoValor: $entrega->repeticao_valor !== null ? (int) $entrega->repeticao_valor : null,
            repeticaoUnidade: $entrega->repeticao_unidade,
            iniciarAutomaticamente: (bool) $entrega->iniciar_automaticamente,
            destinatario: $entrega->destinatario,
            unidadeId: $entrega->unidade_id,
            unidadeSigla: $entrega->unidade?->sigla,
            unidadeNome: $entrega->unidade?->nome,
            pontoFocalId: $entrega->ponto_focal_id,
            pontoFocalNome: $entrega->pontoFocal?->nome_exibicao,
            situacao: $entrega->situacao->value,
            situacaoLabel: $entrega->situacao->label(),
            situacaoComplementar: $situacaoComplementar,
            etiquetas: is_array($entrega->etiquetas) ? $entrega->etiquetas : [],
            vinculoPlanejamento: $resumo->vinculoPlanejamento,
            vinculoCadeiaValor: $resumo->vinculoCadeiaValor,
            participantes: $participantes,
            contribuicoes: $contribuicoes,
            historico: $historico,
            podeGerir: $podeGerir,
            podeGerirRegistroExecucao: $podeGerirRegistroExecucao,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $percentualEsforco = $this->esforcoPlanejado > 0
            ? round($this->esforcoRealizado / $this->esforcoPlanejado * 100, 1)
            : 0.0;

        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'plano_entrega_id' => $this->planoEntregaId,
            'plano_entrega_numero' => $this->planoEntregaNumero,
            'plano_versao_tela' => $this->planoVersaoTela,
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'descricao_meta' => $this->descricaoMeta,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'tipo_meta' => $this->tipoMeta,
            'meta_valor' => $this->metaValor,
            'progresso_inicio' => $this->progressoInicio,
            'valor_atingido' => $this->valorAtingido,
            'esforco_planejado' => $this->esforcoPlanejado,
            'esforco_realizado' => $this->esforcoRealizado,
            'esforco_realizado_percentual' => $percentualEsforco,
            'repeticao_ativa' => $this->repeticaoAtiva,
            'repeticao_valor' => $this->repeticaoValor,
            'repeticao_unidade' => $this->repeticaoUnidade,
            'iniciar_automaticamente' => $this->iniciarAutomaticamente,
            'destinatario' => $this->destinatario,
            'unidade_id' => $this->unidadeId,
            'unidade_sigla' => $this->unidadeSigla,
            'unidade_nome' => $this->unidadeNome,
            'ponto_focal_id' => $this->pontoFocalId,
            'ponto_focal_nome' => $this->pontoFocalNome,
            'situacao' => $this->situacao,
            'situacao_label' => $this->situacaoLabel,
            'situacao_complementar' => $this->situacaoComplementar,
            'etiquetas' => $this->etiquetas,
            'vinculo_planejamento' => $this->vinculoPlanejamento,
            'vinculo_cadeia_valor' => $this->vinculoCadeiaValor,
            'participantes' => $this->participantes,
            'contribuicoes' => $this->contribuicoes,
            'historico' => $this->historico,
            'permissoes' => [
                'pode_gerir' => $this->podeGerir,
                // RN01-04: gestão dos Registros de Execução inclui o Ponto Focal,
                // diferente da gestão do ciclo de vida (pode_gerir).
                'pode_gerir_registro_execucao' => $this->podeGerirRegistroExecucao,
            ],
        ];
    }
}
