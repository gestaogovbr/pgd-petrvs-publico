<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\UnidadeRepository;

/**
 * Decide quem pode gerir uma Entrega. A permissão é avaliada em relação à Unidade
 * Executora do Plano de Entregas (ou unidade ascendente), via gestão recursiva.
 *
 * RN10 (ciclo de vida da Entrega — incluir, editar, excluir, iniciar, pausar,
 * continuar, finalizar, cancelar finalização): podem gerir os usuários que
 * possuam, na Unidade Executora do Plano ou em unidade ascendente, uma das
 * atribuições:
 *  I.   chefia titular;
 *  II.  chefia substituta; ou
 *  III. delegado.
 *
 * RN01-04 (Registros de Execução): além das atribuições de gestão acima, também
 * pode gerir o participante identificado como Ponto Focal da Entrega (válido
 * enquanto estiver designado). Os demais usuários com acesso à Entrega podem
 * apenas consultar.
 */
class PlanoEntregaEntregaGestaoPolicy
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    /**
     * RN10: ciclo de vida da Entrega. Gestão recursiva (titular/substituta/delegado)
     * na Unidade Executora do Plano ou ascendente. NÃO contempla o Ponto Focal.
     */
    public function podeGerirCicloVida(PlanoEntrega $plano, string $usuarioId): bool
    {
        return $this->isGestorRecursivoDoPlano($plano, $usuarioId);
    }

    /**
     * RN01-04: Registros de Execução. Gestão recursiva (titular/substituta/delegado)
     * na Unidade Executora do Plano ou ascendente OU Ponto Focal da Entrega.
     */
    public function podeGerirRegistroExecucao(PlanoEntrega $plano, PlanoEntregaEntrega $entrega, string $usuarioId): bool
    {
        if ($this->isPontoFocal($entrega, $usuarioId)) {
            return true;
        }

        return $this->isGestorRecursivoDoPlano($plano, $usuarioId);
    }

    /** RN10/RN01: gestor recursivo (com delegado) da Unidade Executora do Plano. */
    private function isGestorRecursivoDoPlano(PlanoEntrega $plano, string $usuarioId): bool
    {
        return $this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioId, true);
    }

    /** RN02: Ponto Focal atualmente designado para a Entrega. */
    private function isPontoFocal(PlanoEntregaEntrega $entrega, string $usuarioId): bool
    {
        return $entrega->ponto_focal_id !== null && $entrega->ponto_focal_id === $usuarioId;
    }
}
