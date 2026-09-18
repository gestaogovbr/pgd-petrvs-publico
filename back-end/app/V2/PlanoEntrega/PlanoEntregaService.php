<?php

namespace App\V2\PlanoEntrega;

use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaStoreDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaIndexValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaStoreValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class PlanoEntregaService
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaIndexValidator $indexValidator,
        private readonly PlanoEntregaStoreValidator $storeValidator,
        private readonly PlanoEntregaAuthorizationValidator $authorizationValidator,
    ) {}

    public function store(array $data): PlanoEntrega
    {
        $dto = PlanoEntregaStoreDTO::fromArray($data, Auth::id());

        $this->storeValidator->validarAutorizacao($dto);
        $this->storeValidator->validar($dto);

        return $this->planoEntregaRepository->create($dto->toArray());
    }

    /**
     * @return array{plano: PlanoEntrega, indicadores: array<string, mixed>, permissoes: array<string, bool>}
     */
    public function show(string $id): array
    {
        $usuarioId = (string) Auth::id();
        $plano = $this->authorizationValidator->autorizarLeitura($id, $usuarioId);

        $indicadores = $this->planoEntregaRepository->buscarIndicadores($id);

        return [
            'plano' => $plano,
            'indicadores' => $indicadores->toArray(),
            'permissoes' => [
                'pode_gerir' => $this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioId, true),
                'pode_homologar_avaliar' => $this->unidadeRepository->isUsuarioChefiaEmUnidadeSuperior($plano->unidade_id, $usuarioId),
            ],
        ];
    }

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

        $planosTrabalhoMap = $this->planoEntregaRepository->planosTrabalhoCountPorPlanosEntrega($ids);
        $esforcoMap = $this->planoEntregaRepository->esforcoTotalPorPlanosEntrega($ids);
        $esforcoRealizadoMap = $this->planoEntregaRepository->esforcoRealizadoPorPlanosEntrega($ids);
        $mediaAlcanceMap = $this->planoEntregaRepository->mediaAlcanceMetasPorPlanosEntrega($ids);

        foreach ($result->items() as $plano) {
            $plano->planos_trabalho_count = $planosTrabalhoMap[$plano->id] ?? 0;
            $plano->esforco_total = $esforcoMap[$plano->id] ?? 0.0;
            $plano->esforco_realizado = $esforcoRealizadoMap[$plano->id] ?? 0.0;
            $plano->media_alcance_metas = $mediaAlcanceMap[$plano->id] ?? 0.0;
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
