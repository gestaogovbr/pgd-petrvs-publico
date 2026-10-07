<?php

declare(strict_types=1);

namespace App\V2\Unidade;

use App\Cache\GestorHierarquiaCache;
use App\Repository\UnidadeRepository;
use App\V2\Unidade\DTOs\UnidadeIndexDTO;
use App\V2\Unidade\DTOs\UnidadeResumoDTO;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class UnidadeService
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function index(UnidadeIndexDTO $dto): LengthAwarePaginator
    {
        return $this->unidadeRepository->index($dto);
    }

    public function isGestorHierarquia(string $unidadeId): bool
    {
        return $this->unidadeRepository->isUsuarioGestorRecursivo($unidadeId, Auth::id());
    }

    /**
     * #2360 RN10/RN12: Retorna as unidades onde o usuário logado possui atribuição
     * ativa e, opcionalmente, todas as suas subordinadas na cadeia hierárquica.
     *
     * @return UnidadeResumoDTO[]
     */
    public function buscarMinhasUnidades(bool $subordinadas): array
    {
        $usuarioId = Auth::id();

        $unidadeIds = GestorHierarquiaCache::getUnidadesComAtribuicao(
            $usuarioId,
            fn () => $this->unidadeRepository->getUnidadesComAtribuicaoIds($usuarioId),
        );

        if (empty($unidadeIds)) {
            return [];
        }

        if ($subordinadas) {
            $unidadeIds = array_merge($unidadeIds, $this->resolverSubordinadas($unidadeIds));
        }

        $unidadeIds = array_values(array_unique($unidadeIds));

        return $this->unidadeRepository->buscarResumoPorIds($unidadeIds)
            ->map(fn ($unidade) => UnidadeResumoDTO::fromModel($unidade))
            ->all();
    }

    /**
     * @param string[] $unidadeIds
     * @return string[]
     */
    private function resolverSubordinadas(array $unidadeIds): array
    {
        $subordinadas = [];

        foreach ($unidadeIds as $unidadeId) {
            $subordinadas = array_merge(
                $subordinadas,
                GestorHierarquiaCache::getSubordinadasRecursivas(
                    $unidadeId,
                    fn () => $this->unidadeRepository->getSubordinadasRecursivasIds([$unidadeId]),
                ),
            );
        }

        return $subordinadas;
    }

    /**
     * #2461 RN02: unidades executoras onde o usuário logado pode criar Plano de Entregas.
     * Considera as unidades geridas (gestor/substituto/delegado) e suas subordinadas,
     * mantendo consistência com a autorização (isUsuarioGestorRecursivo).
     *
     * @return UnidadeResumoDTO[]
     */
    public function buscarUnidadesGerenciadasExecutoras(): array
    {
        $usuarioId = Auth::id();

        $unidadeIds = GestorHierarquiaCache::getUnidadesGeridas(
            $usuarioId,
            fn () => $this->unidadeRepository->getUnidadesGerenciadas($usuarioId)->pluck('id')->all(),
        );

        if (empty($unidadeIds)) {
            return [];
        }

        $unidadeIds = array_merge($unidadeIds, $this->resolverSubordinadas($unidadeIds));
        $unidadeIds = array_values(array_unique($unidadeIds));

        return $this->unidadeRepository->buscarResumoExecutorasPorIds($unidadeIds)
            ->map(fn ($unidade) => UnidadeResumoDTO::fromModel($unidade))
            ->all();
    }
}
