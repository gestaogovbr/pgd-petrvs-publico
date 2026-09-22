<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Enums\EntregaSituacao;
use App\Models\PlanoEntregaEntrega;
use App\V2\StatusService;

/**
 * Transições de situação da Entrega (#2499 - ciclo-de-vida-entrega.md), semânticas
 * por caso de negócio. Cada método nomeia o evento e embute a justificativa,
 * delegando a gravação (histórico + atualização da coluna `situacao`) ao
 * StatusService — mantendo o mesmo padrão de transição de PT e PE.
 *
 * Alguns eventos definem campos adicionais na Entrega (datas efetivas, situação
 * anterior à finalização); esses atributos são aplicados no model antes da
 * gravação, que ocorre num único save do StatusService.
 */
class StatusTemplate
{
    /** Inclusão da entrega no momento da criação. */
    public static function incluida(PlanoEntregaEntrega $entrega): void
    {
        self::statusService()->atualizaStatus($entrega, EntregaSituacao::INCLUIDA->value, 'Entrega incluída.');
    }

    /** Início da execução (Incluída → Em andamento), registrando a data efetiva. */
    public static function iniciada(PlanoEntregaEntrega $entrega): void
    {
        $entrega->setAttribute('iniciada_em', now());
        self::statusService()->atualizaStatus($entrega, EntregaSituacao::EM_ANDAMENTO->value, 'Entrega iniciada.');
    }

    /** Pausa da execução (Em andamento → Pausada), com justificativa do usuário. */
    public static function pausada(PlanoEntregaEntrega $entrega, string $justificativa): void
    {
        self::statusService()->atualizaStatus($entrega, EntregaSituacao::PAUSADA->value, $justificativa);
    }

    /** Retomada da execução (Pausada → Em andamento). */
    public static function continuada(PlanoEntregaEntrega $entrega): void
    {
        self::statusService()->atualizaStatus($entrega, EntregaSituacao::EM_ANDAMENTO->value, 'Entrega retomada.');
    }

    /**
     * Finalização (Em andamento/Pausada → Finalizada), preservando a situação anterior
     * (para cancelamento) e a data efetiva.
     */
    public static function finalizada(PlanoEntregaEntrega $entrega): void
    {
        $entrega->setAttribute('situacao_anterior_finalizacao', $entrega->situacao->value);
        $entrega->setAttribute('finalizada_em', now());
        self::statusService()->atualizaStatus($entrega, EntregaSituacao::FINALIZADA->value, 'Entrega finalizada.');
    }

    /** Cancelamento da finalização (Finalizada → situação anterior). */
    public static function finalizacaoCancelada(PlanoEntregaEntrega $entrega, EntregaSituacao $situacaoAnterior): void
    {
        $entrega->setAttribute('situacao_anterior_finalizacao', null);
        $entrega->setAttribute('finalizada_em', null);
        self::statusService()->atualizaStatus($entrega, $situacaoAnterior->value, 'Finalização cancelada.');
    }

    private static function statusService(): StatusService
    {
        return app(StatusService::class);
    }
}
