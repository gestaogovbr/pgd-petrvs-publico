<?php

declare(strict_types=1);

namespace App\Repository\AcompanhamentoEspecial\Eloquent;

use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;
use App\Repository\AcompanhamentoEspecial\Contracts\AcompanhamentoEspecialWriteRepositoryContract;

class EloquentAcompanhamentoEspecialWriteRepository implements AcompanhamentoEspecialWriteRepositoryContract
{
    public function createMarcacao(array $attributes): AcompanhamentoEspecialEntrega
    {
        $model = new AcompanhamentoEspecialEntrega();
        $model->fill($attributes);
        $model->save();

        return $model;
    }

    public function updateMarcacao(string $id, array $attributes): ?AcompanhamentoEspecialEntrega
    {
        $model = AcompanhamentoEspecialEntrega::query()->find($id);
        if ($model === null) {
            return null;
        }
        $model->fill($attributes);
        $model->save();

        return $model;
    }

    public function createCategoria(array $attributes): AcompanhamentoEspecialCategoria
    {
        $model = new AcompanhamentoEspecialCategoria();
        $model->fill($attributes);
        $model->save();

        return $model;
    }

    public function updateCategoria(string $id, array $attributes): ?AcompanhamentoEspecialCategoria
    {
        $model = AcompanhamentoEspecialCategoria::query()->find($id);
        if ($model === null) {
            return null;
        }
        $model->fill($attributes);
        $model->save();

        return $model;
    }

    public function deleteCategoria(string $id): bool
    {
        $model = AcompanhamentoEspecialCategoria::query()->find($id);
        if ($model === null) {
            return false;
        }

        return (bool) $model->delete();
    }

    public function dissociarCategoria(string $usuarioId, string $categoriaId): int
    {
        return AcompanhamentoEspecialEntrega::query()
            ->where('usuario_id', $usuarioId)
            ->where('categoria_id', $categoriaId)
            ->update(['categoria_id' => null]);
    }

    public function deleteMarcacoesDaEntrega(string $entregaId): int
    {
        return (int) AcompanhamentoEspecialEntrega::withTrashed()
            ->where('plano_entrega_entrega_id', $entregaId)
            ->forceDelete();
    }
}
