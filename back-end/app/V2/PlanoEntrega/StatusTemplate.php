<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega;

use App\Enums\PlanoEntregaStatus;
use App\Models\PlanoEntrega;
use App\V2\StatusService;

/**
 * Transições de status do Plano de Entregas (#2498), semânticas por
 * caso de negócio. Cada método nomeia o evento e embute a justificativa, delegando
 * a gravação (histórico em status_justificativas + atualização do status) ao
 * StatusService — mantendo um único padrão de transição entre PT, PE e Entrega.
 */
class StatusTemplate
{
    /** Inclusão do plano (Rascunho) no momento da criação. */
    public static function incluido(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::INCLUIDO->value,
            'O Plano de Entregas foi criado nesta data.',
        );
    }

    /** Envio para homologação (Rascunho → Aguardando Homologação). */
    public static function enviadoParaHomologacao(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::HOMOLOGANDO->value,
            'Plano enviado para homologação.',
        );
    }

    /** Dispensa de homologação: vai direto para execução (Rascunho → Em Execução). */
    public static function dispensadoDeHomologacao(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::ATIVO->value,
            'Plano dispensado de homologação; enviado diretamente para execução.',
        );
    }

    /** Cancelamento do envio para homologação (Aguardando Homologação → Rascunho). */
    public static function homologacaoCancelada(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::INCLUIDO->value,
            'Envio para homologação cancelado; plano retornado ao planejamento.',
        );
    }

    /** Homologação do plano (Aguardando Homologação → Em Execução). */
    public static function homologado(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::ATIVO->value,
            'Plano homologado; disponível para vinculação de Planos de Trabalho.',
        );
    }

    /** Envio para avaliação (Em Execução → Aguardando Avaliação). */
    public static function enviadoParaAvaliacao(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::CONCLUIDO->value,
            'Plano enviado para avaliação do nível hierárquico superior.',
        );
    }

    /** Cancelamento do envio para avaliação (Aguardando Avaliação → Em Execução). */
    public static function envioAvaliacaoCancelado(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::ATIVO->value,
            'Envio para avaliação cancelado; plano retornado à execução.',
        );
    }

    /** Avaliação do plano pela chefia superior (Aguardando Avaliação → Avaliado). */
    public static function avaliado(PlanoEntrega $plano): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::AVALIADO->value,
            'Plano de Entregas avaliado pela chefia do nível hierárquico superior.',
        );
    }

    /**
     * #2498 RN63-68: cancelamento da avaliação pelo Administrador Master
     * (Avaliado → Aguardando Avaliação).
     */
    public static function avaliacaoCancelada(PlanoEntrega $plano, string $justificativa): void
    {
        self::statusService()->atualizaStatus(
            $plano,
            PlanoEntregaStatus::CONCLUIDO->value,
            $justificativa,
        );
    }

    private static function statusService(): StatusService
    {
        return app(StatusService::class);
    }
}
