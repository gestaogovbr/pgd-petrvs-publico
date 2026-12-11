<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

use App\Enums\StatusEnum;
use App\Models\PlanoTrabalho;
use Carbon\Carbon;

/**
 * RN23-RN27: Plano de Trabalho com contribuição vinculada à Entrega, usado na
 * validação de alteração de datas (PlanoEntregaEntregaUpdateValidator).
 */
class PlanoTrabalhoValidacaoDatasDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly ?string $dataInicio,
        public readonly ?string $dataFim,
        public readonly bool $possuiPeriodoAvaliativoEnviado,
    ) {}

    /**
     * Mapeia um Plano de Trabalho com a contagem de períodos avaliativos enviados
     * à avaliação carregada (withCount 'possui_periodo_avaliativo_enviado').
     * As datas do PT não têm cast no model (strings do banco); normaliza para Y-m-d.
     */
    public static function fromPlanoTrabalho(PlanoTrabalho $pt): self
    {
        $count = $pt->getAttribute('possui_periodo_avaliativo_enviado');

        return new self(
            id: $pt->id,
            status: $pt->status,
            dataInicio: $pt->data_inicio !== null ? Carbon::parse($pt->data_inicio)->format('Y-m-d') : null,
            dataFim: $pt->data_fim !== null ? Carbon::parse($pt->data_fim)->format('Y-m-d') : null,
            possuiPeriodoAvaliativoEnviado: is_int($count) && $count > 0,
        );
    }

    /**
     * RN23: bloqueio por PT concluído, ou PT em execução com período avaliativo
     * Aguardando Avaliação (CONCLUIDO) ou Avaliado (AVALIADO).
     */
    public function bloqueiaAlteracaoDatas(): bool
    {
        if ($this->status === StatusEnum::CONCLUIDO->value) {
            return true;
        }

        return $this->status === StatusEnum::ATIVO->value && $this->possuiPeriodoAvaliativoEnviado;
    }
}
