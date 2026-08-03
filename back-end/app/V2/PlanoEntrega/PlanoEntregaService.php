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

        $result = $this->planoEntregaRepository->buscarPlanosEntregaListagem($filtro);

        $this->enriquecerComDadosGerenciais($result);

        return $result;
    }

    private function enriquecerComDadosGerenciais(LengthAwarePaginator $result): void
    {
        $ids = collect($result->items())->pluck('id')->all();

        if (empty($ids)) {
            return;
        }

        $participantesMap = $this->planoEntregaRepository->participantesPorPlanosEntrega($ids);
        $planosTrabalhoMap = $this->planoEntregaRepository->planosTrabalhoCountPorPlanosEntrega($ids);
        $esforcoMap = $this->planoEntregaRepository->esforcoTotalPorPlanosEntrega($ids);

        foreach ($result->items() as $plano) {
            $participantes = $participantesMap[$plano->id] ?? ['propria_unidade' => 0, 'outras_unidades' => 0];
            $plano->participantes_propria_unidade = $participantes['propria_unidade'];
            $plano->participantes_outras_unidades = $participantes['outras_unidades'];
            $plano->planos_trabalho_count = $planosTrabalhoMap[$plano->id] ?? 0;
            $plano->esforco_total = $esforcoMap[$plano->id] ?? 0.0;
        }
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
