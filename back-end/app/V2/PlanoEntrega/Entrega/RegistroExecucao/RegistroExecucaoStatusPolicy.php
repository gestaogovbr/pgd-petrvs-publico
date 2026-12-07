<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Enums\EntregaSituacao;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;

/**
 * Registros de Execução só podem ser geridos com o Plano Em Execução e a Entrega não Finalizada.
 */
class RegistroExecucaoStatusPolicy
{
    public function __construct(
        private readonly PlanoEntregaStatusPolicy $planoStatusPolicy,
    ) {}

    public function permiteRegistro(PlanoEntrega $plano, PlanoEntregaEntrega $entrega): bool
    {
        return $this->planoEmExecucao($plano) && !$this->entregaFinalizada($entrega);
    }

    public function planoEmExecucao(PlanoEntrega $plano): bool
    {
        return $this->planoStatusPolicy->isEmExecucao((string) $plano->status);
    }

    public function entregaFinalizada(PlanoEntregaEntrega $entrega): bool
    {
        return $entrega->situacao === EntregaSituacao::FINALIZADA;
    }
}
