<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaVinculo\Eloquent;

use App\Factories\VinculoEntregaFactory;
use App\Models\PlanoEntregaEntregaVinculo;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoWriteRepositoryContract;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\SecaoVinculoDTO;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @extends AbstractEloquentWriteRepository<PlanoEntregaEntregaVinculo>
 */
class EloquentPlanoEntregaEntregaVinculoWriteRepository extends AbstractEloquentWriteRepository implements PlanoEntregaEntregaVinculoWriteRepositoryContract
{
    public function __construct(PlanoEntregaEntregaVinculo $model)
    {
        $this->model = $model;
    }

    public function sincronizarObjetivos(string $entregaId, array $objetivoIds): array
    {
        return $this->sincronizar(SecaoVinculoDTO::planejamento(), $entregaId, $objetivoIds);
    }

    public function sincronizarProcessos(string $entregaId, array $processoIds): array
    {
        return $this->sincronizar(SecaoVinculoDTO::cadeiaValor(), $entregaId, $processoIds);
    }

    public function sincronizarVinculosEntregas(string $entregaId, array $entregaVinculadaIds): array
    {
        return $this->sincronizar(SecaoVinculoDTO::entregas(), $entregaId, $entregaVinculadaIds);
    }

    /**
     * Diff genérico: compara o estado atual (não soft-deletado) com os ids desejados,
     * cria os novos (via Factory, na tabela específica) e soft-deleta os removidos.
     *
     * @param list<string> $desejadosIds
     * @return array{incluidos: int, removidos: int}
     */
    private function sincronizar(SecaoVinculoDTO $secao, string $entregaId, array $desejadosIds): array
    {
        $desejados = array_values(array_unique($desejadosIds));

        // Para vínculos Entrega-Entrega, deriva e persiste a direção hierárquica
        // (SUPERIOR/SUBORDINADA/MESMA_UNIDADE/INDEFINIDA) no momento da criação.
        $derivadorDirecao = $secao->tipo->isEntrega()
            ? function (string $entregaDonaId, string $entregaVinculadaId): string {
                $dona = \App\Models\PlanoEntregaEntrega::find($entregaDonaId);
                $vinculada = \App\Models\PlanoEntregaEntrega::find($entregaVinculadaId);

                if ($dona === null || $vinculada === null) {
                    return \App\Enums\DirecaoVinculoEntrega::INDEFINIDA->value;
                }

                return app(\App\V2\PlanoEntrega\Entrega\Vinculo\DerivadorDirecaoVinculo::class)
                    ->derivar($dona, $vinculada)
                    ->value;
            }
            : null;

        return DB::transaction(function () use ($secao, $entregaId, $desejados, $derivadorDirecao): array {
            $atuais = $this->queryDaEntrega($secao, $entregaId)
                ->pluck($secao->coluna)
                ->map(static fn ($v): string => (string) $v)
                ->all();

            $incluir = array_values(array_diff($desejados, $atuais));
            $remover = array_values(array_diff($atuais, $desejados));

            foreach ($incluir as $elementoId) {
                VinculoEntregaFactory::criar($secao, $entregaId, $elementoId, $derivadorDirecao);
            }

            if ($remover !== []) {
                $this->queryDaEntrega($secao, $entregaId)->whereIn($secao->coluna, $remover)->delete();
            }

            return [
                'incluidos' => count($incluir),
                'removidos' => count($remover),
            ];
        });
    }

    /**
     * Query da tabela de junção da seção, filtrada pela entrega "dona" do vínculo.
     *
     * @return \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>
     */
    private function queryDaEntrega(SecaoVinculoDTO $secao, string $entregaId): Builder
    {
        return $secao->modelClass::query()->where('entrega_id', $entregaId);
    }
}
