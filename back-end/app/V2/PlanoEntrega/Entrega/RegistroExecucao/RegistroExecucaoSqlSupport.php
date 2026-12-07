<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao;

/**
 * Fragmentos SQL dos Registros de Execução para consultas cruas de outros contextos.
 */
final class RegistroExecucaoSqlSupport
{
    /** Id do último Registro de Execução da entrega `pee` (maior periodo_fim, desempate por created_at). */
    public const ULTIMO_REGISTRO_ID_SQL = 'SELECT re2.id FROM planos_entregas_entregas_registros_execucao re2'
        . ' WHERE re2.plano_entrega_entrega_id = pee.id AND re2.deleted_at IS NULL'
        . ' ORDER BY re2.periodo_fim DESC, re2.created_at DESC LIMIT 1';
}
