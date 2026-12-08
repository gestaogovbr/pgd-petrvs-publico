<?php

declare(strict_types=1);

namespace App\Repository\Perfil\Eloquent;

use App\Cache\PerfilCache;
use App\Models\Perfil;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\Perfil\Contracts\PerfilReadRepositoryContract;
use Illuminate\Support\Collection;

final class EloquentPerfilReadRepository extends AbstractEloquentReadRepository implements PerfilReadRepositoryContract
{
    public function __construct(Perfil $model)
    {
        $this->model = $model;
    }

    public function find(string|int $id): ?Perfil
    {
        $atributos = PerfilCache::getPerfil(
            (string) $id,
            fn (): ?array => $this->query()->find($id)?->getAttributes(),
        );

        return $this->hidratar($atributos);
    }

    /**
     * @param array<int, string|int> $ids
     * @return Collection<int, Perfil>
     */
    public function findMany(array $ids): Collection
    {
        return collect(array_unique($ids))
            ->map(fn (string|int $id): ?Perfil => $this->find($id))
            ->filter()
            ->values();
    }

    public function findByNivel(int $nivel): ?Perfil
    {
        $atributos = PerfilCache::getPerfilPorNivel(
            $nivel,
            fn (): ?array => $this->query()->where('nivel', $nivel)->first()?->getAttributes(),
        );

        return $this->hidratar($atributos);
    }

    /**
     * @return string[]
     */
    public function getCodigosCapacidades(string $perfilId): array
    {
        return PerfilCache::getCodigosCapacidades(
            $perfilId,
            fn (): array => $this->carregarCodigosCapacidades($perfilId),
        );
    }

    /**
     * @return string[]
     */
    private function carregarCodigosCapacidades(string $perfilId): array
    {
        /** @var Perfil|null $perfil */
        $perfil = $this->query()->find($perfilId);

        return $perfil?->capacidades()
            ->with('tipoCapacidade')
            ->get()
            ->map(fn ($capacidade): string => $capacidade->tipoCapacidade->codigo)
            ->all() ?? [];
    }

    /**
     * @param array<string, mixed>|null $atributos
     */
    private function hidratar(?array $atributos): ?Perfil
    {
        if ($atributos === null) {
            return null;
        }

        /** @var Perfil */
        return $this->model->newFromBuilder($atributos);
    }
}
