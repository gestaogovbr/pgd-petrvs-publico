<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

use App\Enums\RepeticaoUnidade;
use App\Enums\TipoMeta;
use Carbon\Carbon;

class PlanoEntregaEntregaStoreDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $descricaoEntrega,
        public readonly string $descricao,
        public readonly string $dataInicio,
        public readonly string $dataFim,
        public readonly bool $iniciarAutomaticamente,
        public readonly TipoMeta $tipoMeta,
        public readonly float $metaValor,
        public readonly float $progressoInicio,
        public readonly string $descricaoMeta,
        public readonly bool $repeticaoAtiva,
        public readonly ?int $repeticaoValor,
        public readonly ?RepeticaoUnidade $repeticaoUnidade,
        public readonly string $demandanteId,
        public readonly string $destinatario,
    ) {}

    public static function fromArray(array $data, string $planoEntregaId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            descricaoEntrega: $data['descricao_entrega'],
            descricao: $data['descricao'],
            dataInicio: $data['data_inicio'],
            dataFim: $data['data_fim'],
            iniciarAutomaticamente: (bool) ($data['iniciar_automaticamente'] ?? false),
            tipoMeta: TipoMeta::from($data['tipo_meta']),
            metaValor: (float) $data['meta_valor'],
            progressoInicio: (float) $data['progresso_inicio'],
            descricaoMeta: $data['descricao_meta'],
            repeticaoAtiva: (bool) ($data['repeticao_ativa'] ?? false),
            repeticaoValor: isset($data['repeticao_valor']) ? (int) $data['repeticao_valor'] : null,
            repeticaoUnidade: isset($data['repeticao_unidade']) ? RepeticaoUnidade::from($data['repeticao_unidade']) : null,
            demandanteId: $data['demandante_id'],
            destinatario: $data['destinatario'],
        );
    }

    /** @return array<string, mixed> */
    public function toModelArray(): array
    {
        $chave = $this->tipoMeta->chaveValor();

        return [
            'plano_entrega_id' => $this->planoEntregaId,
            'descricao_entrega' => $this->descricaoEntrega,
            'descricao' => $this->descricao,
            'data_inicio' => Carbon::parse($this->dataInicio)->format('Y-m-d'),
            'data_fim' => Carbon::parse($this->dataFim)->format('Y-m-d'),
            'iniciar_automaticamente' => $this->iniciarAutomaticamente,
            'meta' => [$chave => $this->metaValor],
            'realizado' => [$chave => 0],
            'progresso_inicio' => [$chave => $this->progressoInicio],
            'descricao_meta' => $this->descricaoMeta,
            'repeticao_ativa' => $this->repeticaoAtiva,
            'repeticao_valor' => $this->repeticaoAtiva ? $this->repeticaoValor : null,
            'repeticao_unidade' => $this->repeticaoAtiva ? $this->repeticaoUnidade?->value : null,
            'unidade_id' => $this->demandanteId,
            'destinatario' => $this->destinatario,
            'situacao' => \App\Enums\EntregaSituacao::INCLUIDA->value,
        ];
    }
}
