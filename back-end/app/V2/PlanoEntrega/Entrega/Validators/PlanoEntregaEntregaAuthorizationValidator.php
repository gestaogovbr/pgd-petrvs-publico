<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaGestaoPolicy;

/**
 * Autorização para gerenciamento de entregas de um Plano de Entregas.
 *
 * Carrega o Plano de Entregas e o devolve para reuso no service, evitando
 * uma nova consulta ao banco.
 */
class PlanoEntregaEntregaAuthorizationValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly PlanoEntregaEntregaGestaoPolicy $gestaoPolicy,
    ) {}

    public function validar(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        return $plano;
    }

    /**
     * RN01-04: autoriza a gestão (inclusão/edição) de uma Entrega já carregada.
     * Lança ForbiddenException quando o usuário só tem acesso de consulta.
     */
    public function autorizarGestaoEntrega(PlanoEntregaEntrega $entrega, string $usuarioLogadoId): void
    {
        if (!$this->gestaoPolicy->podeGerir($entrega, $usuarioLogadoId)) {
            throw new ForbiddenException('Usuário sem permissão para gerenciar esta Entrega.');
        }
    }

    /** RN01-04: indica se o usuário pode gerir a Entrega (para exposição de permissões). */
    public function podeGerirEntrega(PlanoEntregaEntrega $entrega, string $usuarioLogadoId): bool
    {
        return $this->gestaoPolicy->podeGerir($entrega, $usuarioLogadoId);
    }
}
