<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;

/**
 * Autorização das ações de ciclo de vida do Plano de Entregas (#2498).
 *
 * - Incluir/Editar/Excluir/Arquivar/Desarquivar/Clonar (RN05/14/24/69/75/81):
 *   chefia titular/substituta/delegado na Unidade Executora ou ascendente
 *   (gestor recursivo com delegado).
 * - Enviar/Cancelar homologação e Enviar/Cancelar avaliação (RN29/37/47/52):
 *   exclusivamente chefia titular/substituta na Unidade Executora ou ascendente
 *   (gestor recursivo SEM delegado).
 * - Homologar/Avaliar (RN42/RN57): chefia titular/substituta em qualquer unidade
 *   hierarquicamente superior à Unidade Executora.
 */
class PlanoEntregaLifecycleAuthorizationValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    /**
     * @param bool $incluirDelegado quando false, apenas chefia titular/substituta
     *                              (RN29/37/47/52); quando true, inclui delegado
     *                              (RN05/14/24/69/75/81).
     */
    public function autorizarGestao(
        string $planoEntregaId,
        string $usuarioLogadoId,
        string $mensagem,
        bool $incluirDelegado = true,
    ): PlanoEntrega {
        $plano = $this->buscar($planoEntregaId);

        if (!$this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioLogadoId, $incluirDelegado)) {
            throw new ForbiddenException($mensagem);
        }

        return $plano;
    }

    public function autorizarHomologacao(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->buscar($planoEntregaId);

        if (!$this->unidadeRepository->isUsuarioChefiaEmUnidadeSuperior($plano->unidade_id, $usuarioLogadoId)) {
            throw new ForbiddenException('Usuário sem atribuição de chefia em unidade hierarquicamente superior à unidade executora.');
        }

        return $plano;
    }

    /**
     * #2461 RN64: avaliar o Plano de Entregas exige chefia titular/substituta em
     * unidade hierarquicamente superior à Unidade Executora (mesma regra da
     * homologação).
     */
    public function autorizarAvaliacao(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->buscar($planoEntregaId);

        if (!$this->unidadeRepository->isUsuarioChefiaEmUnidadeSuperior($plano->unidade_id, $usuarioLogadoId)) {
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
}
