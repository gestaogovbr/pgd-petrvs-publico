<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaContribuicao\Eloquent;

use App\Models\PlanoEntregaContribuicao;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaContribuicao\Contracts\PlanoEntregaContribuicaoWriteRepositoryContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @extends AbstractEloquentWriteRepository<PlanoEntregaContribuicao>
 */
class EloquentPlanoEntregaContribuicaoWriteRepository extends AbstractEloquentWriteRepository implements PlanoEntregaContribuicaoWriteRepositoryContract
{
    public function __construct(PlanoEntregaContribuicao $model)
    {
        $this->model = $model;
    }

    public function substituirDoPlano(string $planoEntregaId, array $linhas): void
    {
        DB::transaction(function () use ($planoEntregaId, $linhas) {
            // Carrega os models e os exclui individualmente para disparar os
            // eventos de exclusão exigidos pelo mecanismo de envio/replicação
            // (forceDelete em massa via query builder não os aciona).
            $existentes = $this->model->newQuery()
                ->where('plano_entrega_id', $planoEntregaId)
                ->get();

            foreach ($existentes as $contribuicao) {
                $contribuicao->forceDelete();
            }

            if ($linhas === []) {
                return;
            }

            $agora = now();
            $registros = array_map(fn (array $linha) => [
                'id' => (string) Str::uuid(),
                'plano_entrega_id' => $planoEntregaId,
                'plano_entrega_entrega_id' => $linha['plano_entrega_entrega_id'],
                'usuario_id' => $linha['usuario_id'],
                'percentual' => $linha['percentual'],
                'created_at' => $agora,
                'updated_at' => $agora,
            ], $linhas);

            $this->model->newQuery()->insert($registros);
        });
    }

    /**
     * RN25: substitui apenas as contribuições do usuário informado no plano,
     * preservando as células dos demais participantes.
     */
    public function substituirDoPlanoParaUsuario(string $planoEntregaId, string $usuarioId, array $linhas): void
    {
        DB::transaction(function () use ($planoEntregaId, $usuarioId, $linhas) {
            $existentes = $this->model->newQuery()
                ->where('plano_entrega_id', $planoEntregaId)
                ->where('usuario_id', $usuarioId)
                ->get();

            foreach ($existentes as $contribuicao) {
                $contribuicao->forceDelete();
            }

            if ($linhas === []) {
                return;
            }

            $agora = now();
            $registros = array_map(fn (array $linha) => [
                'id' => (string) Str::uuid(),
                'plano_entrega_id' => $planoEntregaId,
                'plano_entrega_entrega_id' => $linha['plano_entrega_entrega_id'],
                'usuario_id' => $usuarioId,
                'percentual' => $linha['percentual'],
                'created_at' => $agora,
                'updated_at' => $agora,
            ], $linhas);

            $this->model->newQuery()->insert($registros);
        });
    }
}
