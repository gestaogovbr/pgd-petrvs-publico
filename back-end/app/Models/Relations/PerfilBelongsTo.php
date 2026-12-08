<?php

declare(strict_types=1);

namespace App\Models\Relations;

use App\Models\Perfil;
use App\Repository\PerfilRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BelongsTo para Perfil que lê do PerfilCache no lazy load e no eager load.
 * Consultas com restrições adicionais na relação continuam indo ao banco.
 *
 * @extends BelongsTo<Perfil, Model>
 */
class PerfilBelongsTo extends BelongsTo
{
    /** @var array<int, string|int> */
    private array $idsEager = [];

    public function getResults()
    {
        $chave = $this->child->{$this->foreignKey};
        if ($chave === null) {
            return $this->getDefaultFor($this->parent);
        }

        return $this->repository()->find($chave) ?: $this->getDefaultFor($this->parent);
    }

    public function addEagerConstraints(array $models)
    {
        $this->idsEager = $this->getEagerModelKeys($models);
        parent::addEagerConstraints($models);
    }

    public function getEager()
    {
        if (count($this->query->getQuery()->wheres) > 1) {
            return parent::getEager();
        }

        $perfis = new Collection($this->repository()->findMany($this->idsEager)->all());
        if ($perfis->isNotEmpty() && $this->query->getEagerLoads() !== []) {
            $this->query->eagerLoadRelations($perfis->all());
        }

        return $perfis;
    }

    private function repository(): PerfilRepository
    {
        return app(PerfilRepository::class);
    }
}
