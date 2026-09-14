<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;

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
    ) {}

    public function validar(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        // TODO: Autorização (quem pode gerenciar entregas) e guards de ciclo de vida
        // do Plano de Entregas serão implementados no card de ciclo de vida do PE.

        return $plano;
    }
}
