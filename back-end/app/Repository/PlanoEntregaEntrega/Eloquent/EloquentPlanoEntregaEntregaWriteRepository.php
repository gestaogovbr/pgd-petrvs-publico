<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Eloquent;

use App\Enums\EntregaSituacao;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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

    public function proximoNumero(): int
    {
        return (int) DB::select('CALL sequence_plano_entrega_entrega_numero()')[0]->number;
    }

    public function update(string|int $id, array $attributes): ?Model
    {
        $entrega = parent::update($id, $attributes);
        $entrega?->load('unidade');

        return $entrega;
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

    /**
     * RN71/RN72: exclui (soft delete) a Entrega e, em cascata, as informações a ela
     * diretamente vinculadas definidas em $delete_cascade (comentários, reações,
     * progressos, produtos). O histórico de situação é preservado.
     */
    public function deleteComDependencias(PlanoEntregaEntrega $entrega): void
    {
        $entrega->deleteCascade();
    }

    public function iniciarPeloSistema(PlanoEntregaEntrega $entrega): void
    {
        $entrega->setAttribute('situacao', EntregaSituacao::EM_ANDAMENTO->value);
        $entrega->setAttribute('iniciada_em', now());
        $entrega->save();
    }
}
