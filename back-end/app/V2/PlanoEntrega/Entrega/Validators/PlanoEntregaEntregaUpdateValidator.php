<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;

class PlanoEntregaEntregaUpdateValidator
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function validar(PlanoEntregaEntregaUpdateDTO $dto, PlanoEntregaEntrega $entrega): void
    {
        $this->validarDemandanteExiste($dto->demandanteId);

        // TODO: Validar restrições de edição baseadas no ciclo de vida da entrega (RN51)

        PlanoEntregaEntregaStoreValidator::validarRepeticaoPeriodica(
            $dto->repeticaoAtiva,
            $dto->repeticaoValor,
            $dto->repeticaoUnidade,
            $dto->dataInicio,
            $dto->dataFim,
        );
    }

    private function validarDemandanteExiste(string $demandanteId): void
    {
        $unidade = $this->unidadeRepository->findById($demandanteId);

        if (!$unidade) {
            throw new ValidateException('A unidade demandante informada não foi encontrada.');
        }
    }
}
