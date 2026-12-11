<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Models que possuem status e podem ter transições registradas via StatusService.
 *
 * Modelos permitidos: PlanoEntrega, PlanoEntregaEntrega, PlanoTrabalho,
 * PlanoTrabalhoConsolidacao, Atividade, Usuario.
 *
 * O StatusService aplica um algoritmo fixo (Template Method): registra o histórico
 * em status_justificativas usando getStatusFkColumn() e atualiza a coluna de status
 * do próprio model indicada por getStatusColumn(). As implementações fornecem apenas
 * esses dois "passos" variáveis — a maioria retorna a coluna padrão `status`,
 * enquanto a Entrega usa `situacao`.
 */
interface HasStatusHistory
{
    /**
     * Nome da coluna FK na tabela status_justificativas para este model.
     */
    public function getStatusFkColumn(): string;

    /**
     * Nome da coluna de status no próprio model a ser atualizada na transição.
     * Padrão: `status` (ver trait DefaultStatusColumn).
     */
    public function getStatusColumn(): string;
}
