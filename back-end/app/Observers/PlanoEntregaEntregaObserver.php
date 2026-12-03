<?php

namespace App\Observers;

use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntregaRepository;

/**
 * Observer síncrono (pré-persistência) da Entrega do Plano de Entregas.
 *
 * Reúne as responsabilidades que precisam rodar ANTES do INSERT/UPDATE, dentro da
 * mesma transação. Por isso NÃO usa $afterCommit: um observer com $afterCommit adia
 * TODOS os seus métodos para depois do commit, inclusive o `creating`, o que faria o
 * número ser gerado tarde demais (a linha já teria sido inserida com o default 0).
 *
 * As ações pós-commit (agendamento de exportação) ficam em
 * {@see PlanoEntregaEntregaExportObserver}.
 */
class PlanoEntregaEntregaObserver
{
    /**
     * Gera o número identificador sequencial da Entrega antes de persistir. A geração
     * (acesso a dados) é delegada ao repository, mantendo o SQL fora do Model.
     */
    public function creating(PlanoEntregaEntrega $planoEntregaEntrega): void
    {
        if (empty($planoEntregaEntrega->numero)) {
            $planoEntregaEntrega->numero = app(PlanoEntregaEntregaRepository::class)->proximoNumero();
        }
    }
}
