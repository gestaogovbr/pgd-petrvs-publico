<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Models\PlanoEntregaEntrega;
use App\Repository\UnidadeRepository;

/**
 * Decide quem pode gerir uma Entrega (incluir/editar dados, ciclo de vida e
 * Registros de Execução). A permissão é única para toda a Entrega.
 *
 * RN01-04 (Registros de Execução): podem gerir os usuários que, em relação à
 * Unidade da Entrega, sejam:
 *  I.   chefia titular;
 *  II.  chefia substituta;
 *  III. delegado; ou
 *  IV.  participante identificado como Ponto Focal da Entrega (RN02 — válida
 *       enquanto o usuário estiver designado como Ponto Focal).
 *
 * Os demais usuários com acesso à Entrega podem apenas consultar (RN04).
 */
class PlanoEntregaEntregaGestaoPolicy
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function podeGerir(PlanoEntregaEntrega $entrega, string $usuarioId): bool
    {
        if ($this->isPontoFocal($entrega, $usuarioId)) {
            return true;
        }

        return $this->isChefiaOuDelegado($entrega->unidade_id, $usuarioId);
    }

    /** RN01.IV/RN02: Ponto Focal atualmente designado para a Entrega. */
    private function isPontoFocal(PlanoEntregaEntrega $entrega, string $usuarioId): bool
    {
        return $entrega->ponto_focal_id !== null && $entrega->ponto_focal_id === $usuarioId;
    }

    /** RN01.I-III: chefia titular/substituta/delegado na Unidade da Entrega. */
    private function isChefiaOuDelegado(string $unidadeId, string $usuarioId): bool
    {
        if ($this->unidadeRepository->isUsuarioGestorTitularDaUnidade($unidadeId, $usuarioId)) {
            return true;
        }

        if ($this->unidadeRepository->isUsuarioGestorSubstitutoDaUnidade($unidadeId, $usuarioId)) {
            return true;
        }

        return $this->unidadeRepository->isUsuarioGestorDelegadoDaUnidade($unidadeId, $usuarioId);
    }
}
