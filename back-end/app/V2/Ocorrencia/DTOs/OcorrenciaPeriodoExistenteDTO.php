<?php

declare(strict_types=1);

namespace App\V2\Ocorrencia\DTOs;

use App\Models\Afastamento;
use Carbon\Carbon;

class OcorrenciaPeriodoExistenteDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $motivo,
        public readonly string $dataInicio,
        public readonly string $dataFim,
    ) {}

    public static function fromAfastamento(Afastamento $afastamento): self
    {
        return new self(
            id: (string) $afastamento->id,
            motivo: (string) ($afastamento->tipoMotivoAfastamento?->nome ?? ''),
            dataInicio: Carbon::parse($afastamento->data_inicio)->toDateString(),
            dataFim: Carbon::parse($afastamento->data_fim)->toDateString(),
        );
    }

    /** @return array{id: string, motivo: string, data_inicio: string, data_fim: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'motivo' => $this->motivo,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
        ];
    }
}
