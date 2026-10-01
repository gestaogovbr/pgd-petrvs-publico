<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Eloquent;

use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaAcompanhamento;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends AbstractEloquentWriteRepository<PlanoEntregaEntrega>
 */
class EloquentPlanoEntregaEntregaWriteRepository extends AbstractEloquentWriteRepository implements PlanoEntregaEntregaWriteRepositoryContract
{
    public function __construct(PlanoEntregaEntrega $model)
    {
        $this->model = $model;
    }

    public function create(array $attributes): Model
    {
        $entrega = parent::create($attributes);
        $entrega->load('unidade');

        return $entrega;
    }

    public function update(string|int $id, array $attributes): ?Model
    {
        $entrega = parent::update($id, $attributes);
        $entrega?->load('unidade');

        return $entrega;
    }

    /**
     * #2461 RN46: marca/desmarca (toggle) a Entrega para Acompanhamento Especial
     * do usuário. Reutiliza registros soft-deletados (restaura) para respeitar a
     * unique(usuario_id, entrega_id). Retorna o novo estado (true = marcada).
     */
    public function toggleAcompanhamentoEspecial(string $usuarioId, string $entregaId): bool
    {
        $existente = PlanoEntregaEntregaAcompanhamento::withTrashed()
            ->where('usuario_id', $usuarioId)
            ->where('plano_entrega_entrega_id', $entregaId)
            ->first();

        if ($existente === null) {
            PlanoEntregaEntregaAcompanhamento::create([
                'id' => Str::uuid()->toString(),
                'usuario_id' => $usuarioId,
                'plano_entrega_entrega_id' => $entregaId,
            ]);

            return true;
        }

        if ($existente->trashed()) {
            $existente->restore();

            return true;
        }

        $existente->delete();

        return false;
    }

    public function createForPlano(string $planoEntregaId, array $attributes): Model
    {
        /** @var PlanoEntregaEntrega $entrega */
        $entrega = $this->model->newQuery()->create(array_merge($attributes, [
            'plano_entrega_id' => $planoEntregaId,
        ]));

        return $entrega;
    }

    public function createVinculos(string $entregaId, array $objetivosIds, array $processosIds): void
    {
        foreach ($objetivosIds as $objetivoId) {
            PlanoEntregaEntregaObjetivo::create([
                'planejamento_objetivo_id' => $objetivoId,
                'entrega_id' => $entregaId,
            ]);
        }

        foreach ($processosIds as $processoId) {
            PlanoEntregaEntregaProcesso::create([
                'cadeia_processo_id' => $processoId,
                'entrega_id' => $entregaId,
            ]);
        }
    }
}
