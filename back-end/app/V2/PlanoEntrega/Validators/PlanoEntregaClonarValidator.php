<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Enums\PlanoEntregaStatus;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;

/**
 * #2498 RN81-90: validação da ação de Clonar um Plano de Entregas.
 *
 * Valida o PE de ORIGEM (existe e não está cancelado) e a permissão de clonagem
 * (RN81 - gestão na Unidade Executora de origem). Os requisitos do NOVO PE
 * (RN83/RN88/RN89) são garantidos pelo PlanoEntregaStoreValidator.
 */
class PlanoEntregaClonarValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function validar(string $planoId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findById($planoId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        if ((string) $plano->status === PlanoEntregaStatus::CANCELADO->value) {
            throw new ValidateException('Planos de Entregas cancelados não podem ser clonados.');
        }

        $this->validarAutorizacao($plano, $usuarioLogadoId);

        return $plano;
    }

    /**
     * #2498 RN81: clonar exige gestão na Unidade Executora de origem
     * (chefia titular, substituta ou delegado).
     */
    private function validarAutorizacao(PlanoEntrega $plano, string $usuarioLogadoId): void
    {
        if ($this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioLogadoId, true)) {
            return;
        }

        throw new ForbiddenException('Usuário não tem permissão para clonar este Plano de Entregas.');
    }
}
