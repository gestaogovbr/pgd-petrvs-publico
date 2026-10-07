<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaVinculo\Eloquent;

use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Models\PlanoEntregaEntregaVinculo;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoWriteRepositoryContract;
use Illuminate\Database\Eloquent\Builder;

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
        return $this->sincronizar(
            fn (): Builder => PlanoEntregaEntregaObjetivo::query()->where('entrega_id', $entregaId),
            'planejamento_objetivo_id',
            $objetivoIds,
            fn (string $elementoId): array => [
                'planejamento_objetivo_id' => $elementoId,
                'entrega_id' => $entregaId,
            ],
        );
    }

    public function sincronizarProcessos(string $entregaId, array $processoIds): array
    {
        return $this->sincronizar(
            fn (): Builder => PlanoEntregaEntregaProcesso::query()->where('entrega_id', $entregaId),
            'cadeia_processo_id',
            $processoIds,
            fn (string $elementoId): array => [
                'cadeia_processo_id' => $elementoId,
                'entrega_id' => $entregaId,
            ],
        );
    }

    public function sincronizarVinculosEntregas(string $entregaId, array $entregaVinculadaIds): array
    {
        return $this->sincronizar(
            fn (): Builder => PlanoEntregaEntregaVinculo::query()->where('entrega_id', $entregaId),
            'entrega_vinculada_id',
            $entregaVinculadaIds,
            fn (string $elementoId): array => [
                'entrega_vinculada_id' => $elementoId,
                'entrega_id' => $entregaId,
            ],
        );
    }

    /**
     * Diff genérico: compara o estado atual (não soft-deletado) com os ids desejados,
     * cria os novos e soft-deleta os removidos.
     *
     * @param callable():Builder $baseQuery query filtrada pela entrega
     * @param list<string> $desejadosIds
     * @param callable(string):array<string, mixed> $atributosNovo
     * @return array{incluidos: int, removidos: int}
     */
    private function sincronizar(callable $baseQuery, string $coluna, array $desejadosIds, callable $atributosNovo): array
    {
        $desejados = array_values(array_unique($desejadosIds));

        $atuais = $baseQuery()->pluck($coluna)->map(static fn ($v): string => (string) $v)->all();

        $incluir = array_values(array_diff($desejados, $atuais));
        $remover = array_values(array_diff($atuais, $desejados));

        foreach ($incluir as $elementoId) {
            $this->criar($coluna, $atributosNovo($elementoId));
        }

        if ($remover !== []) {
            $baseQuery()->whereIn($coluna, $remover)->delete();
        }

        return [
            'incluidos' => count($incluir),
            'removidos' => count($remover),
        ];
    }

    /**
     * Cria um registro na tabela correta inferida pela coluna de elemento.
     *
     * @param array<string, mixed> $atributos
     */
    private function criar(string $coluna, array $atributos): void
    {
        match ($coluna) {
            'planejamento_objetivo_id' => PlanoEntregaEntregaObjetivo::create($atributos),
            'cadeia_processo_id' => PlanoEntregaEntregaProcesso::create($atributos),
            'entrega_vinculada_id' => PlanoEntregaEntregaVinculo::create($atributos),
            default => null,
        };
    }
}
