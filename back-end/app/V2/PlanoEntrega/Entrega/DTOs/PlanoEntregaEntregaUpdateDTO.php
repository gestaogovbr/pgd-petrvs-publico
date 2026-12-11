<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

use App\Enums\TipoMeta;
use Carbon\Carbon;

class PlanoEntregaEntregaUpdateDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly string $descricaoEntrega,
        public readonly string $descricao,
        public readonly string $dataInicio,
        public readonly string $dataFim,
        public readonly TipoMeta $tipoMeta,
        public readonly float $metaValor,
        public readonly string $descricaoMeta,
        public readonly string $demandanteId,
        public readonly string $destinatario,
    ) {}

    public static function fromArray(array $data, string $planoEntregaId, string $entregaId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            descricaoEntrega: $data['descricao_entrega'],
            descricao: $data['descricao'],
            dataInicio: $data['data_inicio'],
            dataFim: $data['data_fim'],
            tipoMeta: TipoMeta::from($data['tipo_meta']),
            metaValor: (float) $data['meta_valor'],
            descricaoMeta: $data['descricao_meta'] ?? '',
            demandanteId: $data['demandante_id'],
            destinatario: $data['destinatario'],
        );
    }

    /** @return array<string, mixed> */
    public function toModelArray(): array
    {
        return [
            'descricao_entrega' => $this->descricaoEntrega,
            'descricao' => $this->descricao,
            'data_inicio' => Carbon::parse($this->dataInicio)->format('Y-m-d'),
            'data_fim' => Carbon::parse($this->dataFim)->format('Y-m-d'),
            'meta' => [$this->tipoMeta->chaveValor() => $this->metaValor],
            'descricao_meta' => $this->descricaoMeta,
            'unidade_id' => $this->demandanteId,
            'destinatario' => $this->destinatario,
        ];
    }
}
