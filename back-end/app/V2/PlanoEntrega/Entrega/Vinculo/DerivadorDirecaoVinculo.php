<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo;

use App\Enums\DirecaoVinculoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\UnidadeRepository;

/**
 * #2495: deriva a direção hierárquica de uma vinculação entre Entregas comparando a
 * unidade da entrega vinculada com a cadeia hierárquica formal da unidade da dona.
 *
 * - SUPERIOR: a vinculada está na cadeia ascendente da dona;
 * - SUBORDINADA: a vinculada está na cadeia descendente da dona;
 * - MESMA_UNIDADE: mesma unidade;
 * - INDEFINIDA: sem relação formal de hierarquia (ou dados ausentes).
 */
class DerivadorDirecaoVinculo
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function derivar(PlanoEntregaEntrega $dona, PlanoEntregaEntrega $vinculada): DirecaoVinculoEntrega
    {
        $unidadeDona = (string) $dona->unidade_id;
        $unidadeVinculada = (string) $vinculada->unidade_id;

        if ($unidadeDona === $unidadeVinculada) {
            return DirecaoVinculoEntrega::MESMA_UNIDADE;
        }

        $ascendentes = $this->unidadeRepository->linhaAscendente($unidadeDona);

        if (in_array($unidadeVinculada, $ascendentes, true)) {
            return DirecaoVinculoEntrega::SUPERIOR;
        }

        if (in_array($unidadeDona, $this->unidadeRepository->getSubordinadasRecursivasIds([$unidadeVinculada]), true)) {
            return DirecaoVinculoEntrega::SUBORDINADA;
        }

        return DirecaoVinculoEntrega::INDEFINIDA;
    }
}
