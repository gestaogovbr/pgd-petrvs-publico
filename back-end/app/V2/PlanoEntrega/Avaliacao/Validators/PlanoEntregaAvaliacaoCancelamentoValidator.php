<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Avaliacao\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Support\AuthenticatedUsuario;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;

/**
 * #2498 RN63/RN65: regras para cancelar a avaliação de um Plano de Entregas.
 * - RN63: ação exclusiva do Administrador Master (capacidade MOD_PENT_CANC_AVAL);
 * - RN65: o Plano de Entregas deve estar no status Avaliado.
 */
class PlanoEntregaAvaliacaoCancelamentoValidator
{
    /** RN63: capacidade atribuída exclusivamente ao perfil Administrador Master (ver CapacidadeSeeder). */
    private const CAPACIDADE_CANCELAR_AVALIACAO = 'MOD_PENT_CANC_AVAL';

    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly PlanoEntregaStatusPolicy $statusPolicy,
    ) {}

    public function autorizar(string $planoEntregaId): PlanoEntrega
    {
        $usuario = AuthenticatedUsuario::logged();

        if ($usuario === null || !$usuario->hasPermissionTo(self::CAPACIDADE_CANCELAR_AVALIACAO)) {
            throw new ForbiddenException('Apenas o Administrador Master pode cancelar a avaliação do Plano de Entregas.');
        }

        return $this->buscar($planoEntregaId);
    }

    public function validar(PlanoEntrega $plano): void
    {
        if (!$this->statusPolicy->isAvaliado((string) $plano->status)) {
            throw new ValidateException('O cancelamento da avaliação só é permitido para planos no status Avaliado.');
        }
    }

    private function buscar(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        return $plano;
    }
}
