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

    /** Carrega o Plano de Entregas (sem checar permissão) e o devolve para reuso. */
    public function validar(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        return $plano;
    }

    /**
     * RN10: autoriza o ciclo de vida da Entrega (incluir, editar, excluir, iniciar,
     * pausar, continuar, finalizar, cancelar finalização). Gestão recursiva
     * (titular/substituta/delegado) na Unidade Executora do Plano ou ascendente.
     */
    public function autorizarCicloVida(PlanoEntrega $plano, string $usuarioLogadoId): void
    {
        if (!$this->gestaoPolicy->podeGerirCicloVida($plano, $usuarioLogadoId)) {
            throw new ForbiddenException('Usuário sem permissão para gerenciar esta Entrega.');
        }
    }

    /** RN10: indica se o usuário pode gerir o ciclo de vida da Entrega (exposição de permissões). */
    public function autorizarCicloVidaBool(PlanoEntrega $plano, string $usuarioLogadoId): bool
    {
        return $this->gestaoPolicy->podeGerirCicloVida($plano, $usuarioLogadoId);
    }

    /**
     * RN01-04: autoriza a gestão de Registros de Execução da Entrega. Gestão recursiva
     * na Unidade Executora do Plano ou ascendente OU Ponto Focal da Entrega.
     */
    public function autorizarRegistroExecucao(PlanoEntrega $plano, PlanoEntregaEntrega $entrega, string $usuarioLogadoId): void
    {
        if (!$this->gestaoPolicy->podeGerirRegistroExecucao($plano, $entrega, $usuarioLogadoId)) {
            throw new ForbiddenException('Usuário sem permissão para gerenciar os Registros de Execução desta Entrega.');
        }
    }

    /** RN01-04: indica se o usuário pode gerir Registros de Execução (exposição de permissões). */
    public function podeGerirRegistroExecucao(PlanoEntrega $plano, PlanoEntregaEntrega $entrega, string $usuarioLogadoId): bool
    {
        return $this->gestaoPolicy->podeGerirRegistroExecucao($plano, $entrega, $usuarioLogadoId);
    }
}
