<?php

namespace App\V2\PlanoEntrega;

use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaIndexValidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class PlanoEntregaService
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaIndexValidator $indexValidator,
    ) {}

    public function index(array $data): LengthAwarePaginator
    {
        $filtro = PlanoEntregaIndexDTO::fromRequest($data, Auth::id());
        $filtro = $this->indexValidator->validar($filtro);

        if ($filtro->subordinadas && $filtro->unidadesId) {
            $idsBase = $filtro->unidadesId;
            $subordinadasIds = $this->unidadeRepository
                ->getSubordinadasRecursivas($idsBase)
                ->pluck('id')
                ->toArray();
            $filtro = $filtro->withUnidadesId(array_values(array_unique(array_merge($idsBase, $subordinadasIds))));
        }

        return $this->planoEntregaRepository->buscarPlanosEntregaListagem($filtro);
    }

    public function buscarPorUnidade(PlanoEntregaBuscaDTO $dto): Collection
    {
        return $this->planoEntregaRepository->findAllByUnidadeId($dto->unidadeId, $dto->dataInicio, $dto->dataFim);
    }

    public function buscarEntregasPorPlano(PlanoEntregaEntregaBuscaDTO $dto): Collection
    {
        return $this->planoEntregaRepository->findAllEntregasByPlanoId($dto->planoEntregaId);
    }
}
