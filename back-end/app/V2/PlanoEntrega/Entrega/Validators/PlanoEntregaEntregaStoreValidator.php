<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Exceptions\ValidateException;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;

class PlanoEntregaEntregaStoreValidator
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function validar(PlanoEntregaEntregaStoreDTO $dto): void
    {
        $this->validarDemandanteExiste($dto->demandanteId);
    }

    private function validarDemandanteExiste(string $demandanteId): void
    {
        $unidade = $this->unidadeRepository->findById($demandanteId);

        if (!$unidade) {
            throw new ValidateException('A unidade demandante informada não foi encontrada.');
        }
    }
}
