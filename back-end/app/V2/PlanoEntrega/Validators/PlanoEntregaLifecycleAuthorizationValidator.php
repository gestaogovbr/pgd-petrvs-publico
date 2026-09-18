<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;

/**
 * Autorização das ações de ciclo de vida do Plano de Entregas (ciclo-de-vida.md).
 *
 * - Ações de gestão (excluir, enviar/cancelar homologação, arquivar, desarquivar):
 *   chefia titular/substituta/delegado na Unidade Executora (gestor recursivo).
 * - Homologar: chefia titular/substituta em qualquer unidade hierarquicamente
 *   superior à Unidade Executora (RN42).
 */
class PlanoEntregaLifecycleAuthorizationValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function autorizarGestao(string $planoEntregaId, string $usuarioLogadoId, string $mensagem): PlanoEntrega
    {
        $plano = $this->buscar($planoEntregaId);

        if (!$this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioLogadoId, true)) {
            throw new ForbiddenException($mensagem);
        }

        return $plano;
    }

    public function autorizarHomologacao(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->buscar($planoEntregaId);

        if (!$this->isChefiaEmUnidadeSuperior($plano->unidade_id, $usuarioLogadoId)) {
            throw new ForbiddenException('Usuário sem atribuição de chefia em unidade hierarquicamente superior à unidade executora.');
        }

        return $plano;
    }

    private function buscar(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        return $plano;
    }

    /**
     * Chefia titular/substituta em qualquer unidade estritamente superior à executora.
     */
    private function isChefiaEmUnidadeSuperior(string $unidadeExecutoraId, string $usuarioId): bool
    {
        $ascendentes = $this->unidadeRepository->linhaAscendente($unidadeExecutoraId);

        foreach ($ascendentes as $unidadeId) {
            if ($unidadeId === $unidadeExecutoraId) {
                continue;
            }

            if ($this->unidadeRepository->isUsuarioChefiaDaUnidade($unidadeId, $usuarioId)) {
                return true;
            }
        }

        return false;
    }
}
