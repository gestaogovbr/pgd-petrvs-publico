<?php

declare(strict_types=1);

namespace App\Repository\AcompanhamentoEspecial\Eloquent;

use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;
use App\Repository\AcompanhamentoEspecial\Contracts\AcompanhamentoEspecialReadRepositoryContract;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoSqlSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class EloquentAcompanhamentoEspecialReadRepository implements AcompanhamentoEspecialReadRepositoryContract
{
    public function findMarcacao(string $usuarioId, string $entregaId): ?AcompanhamentoEspecialEntrega
    {
        /** @var AcompanhamentoEspecialEntrega|null */
        return AcompanhamentoEspecialEntrega::query()
            ->where('usuario_id', $usuarioId)
            ->where('plano_entrega_entrega_id', $entregaId)
            ->first();
    }

    public function findCategoria(string $usuarioId, string $categoriaId): ?AcompanhamentoEspecialCategoria
    {
        /** @var AcompanhamentoEspecialCategoria|null */
        return AcompanhamentoEspecialCategoria::query()
            ->where('usuario_id', $usuarioId)
            ->where('id', $categoriaId)
            ->first();
    }

    public function findCategoriaByNome(string $usuarioId, string $nome, ?string $excetoId = null): ?AcompanhamentoEspecialCategoria
    {
        $query = AcompanhamentoEspecialCategoria::query()
            ->where('usuario_id', $usuarioId)
            ->whereRaw('LOWER(nome) = ?', [mb_strtolower($nome)]);

        if ($excetoId !== null) {
            $query->where('id', '!=', $excetoId);
        }

        /** @var AcompanhamentoEspecialCategoria|null */
        return $query->first();
    }

    public function listCategorias(string $usuarioId): Collection
    {
        return AcompanhamentoEspecialCategoria::query()
            ->where('usuario_id', $usuarioId)
            ->orderBy('nome')
            ->get();
    }

    public function coresEmUso(string $usuarioId): array
    {
        return AcompanhamentoEspecialCategoria::query()
            ->where('usuario_id', $usuarioId)
            ->pluck('cor')
            ->all();
    }

    public function idsMarcados(string $usuarioId, array $entregaIds): array
    {
        if ($entregaIds === []) {
            return [];
        }

        return AcompanhamentoEspecialEntrega::query()
            ->where('usuario_id', $usuarioId)
            ->where('marcado', true)
            ->whereIn('plano_entrega_entrega_id', $entregaIds)
            ->pluck('plano_entrega_entrega_id')
            ->all();
    }

    /**
     * @param list<string>|null $unidadeIdsAcessiveis
     * @return Collection<int, stdClass>
     */
    public function queryEntregasMarcadas(
        string $usuarioId,
        ?string $unidadeId,
        ?string $categoriaId,
        ?array $unidadeIdsAcessiveis,
    ): Collection {
        $query = DB::table('acompanhamento_especial_entregas as aee')
            ->join('planos_entregas_entregas as pee', function ($join): void {
                $join->on('pee.id', '=', 'aee.plano_entrega_entrega_id')
                    ->whereNull('pee.deleted_at');
            })
            ->join('planos_entregas as pe', function ($join): void {
                $join->on('pe.id', '=', 'pee.plano_entrega_id')
                    ->whereNull('pe.deleted_at');
            })
            ->leftJoin('entregas as e', function ($join): void {
                $join->on('e.id', '=', 'pee.entrega_id')
                    ->whereNull('e.deleted_at');
            })
            ->leftJoin('unidades as u_pee', function ($join): void {
                $join->on('u_pee.id', '=', 'pee.unidade_id')
                    ->whereNull('u_pee.deleted_at');
            })
            ->leftJoin('unidades as u_pe', function ($join): void {
                $join->on('u_pe.id', '=', 'pe.unidade_id')
                    ->whereNull('u_pe.deleted_at');
            })
            ->leftJoin('acompanhamento_especial_categorias as cat', function ($join): void {
                $join->on('cat.id', '=', 'aee.categoria_id')
                    ->whereNull('cat.deleted_at');
            })
            ->leftJoin('planos_entregas_entregas_registros_execucao as ultimo_re', function ($join): void {
                $join->whereRaw('ultimo_re.id = (' . RegistroExecucaoSqlSupport::ULTIMO_REGISTRO_ID_SQL . ')');
            })
            ->leftJoin('planos_entregas_entregas_progressos as ultimo_prog', function ($join): void {
                $join->whereRaw('ultimo_prog.id = (
                    SELECT p2.id
                    FROM planos_entregas_entregas_progressos p2
                    WHERE p2.plano_entrega_entrega_id = pee.id
                      AND p2.deleted_at IS NULL
                    ORDER BY p2.data_progresso DESC, p2.created_at DESC
                    LIMIT 1
                )');
            })
            ->select([
                'pee.id',
                DB::raw('COALESCE(pee.unidade_id, pe.unidade_id) as unidade_id'),
                'pee.destinatario',
                'pee.etiquetas',
                'pee.data_inicio',
                'pee.data_fim',
                'ultimo_prog.meta as progresso_meta',
                DB::raw('COALESCE(ultimo_re.acumulado, ultimo_prog.realizado) as progresso_realizado'),
                'pee.meta as cadastro_meta',
                'pee.realizado as cadastro_realizado',
                DB::raw("(SELECT IF(COUNT(*) > 0, COUNT(*),
                        (SELECT COUNT(*) FROM planos_entregas_entregas_progressos p
                            WHERE p.plano_entrega_entrega_id = pee.id AND p.deleted_at IS NULL))
                    FROM planos_entregas_entregas_registros_execucao re
                    WHERE re.plano_entrega_entrega_id = pee.id AND re.deleted_at IS NULL) as qtd_registros_execucao"),
                'pe.id as plano_id',
                'pe.numero as plano_numero',
                'pe.nome as plano_nome',
                'pe.unidade_id as plano_unidade_id',
                DB::raw('COALESCE(u_pee.nome, u_pe.nome, \'\') as unidade_nome'),
                DB::raw('COALESCE(u_pee.sigla, u_pe.sigla, \'\') as unidade_sigla'),
                DB::raw('COALESCE(u_pee.unidade_pai_id, u_pe.unidade_pai_id) as unidade_pai_id'),
                DB::raw('COALESCE(u_pee.path, u_pe.path, \'\') as unidade_path'),
                DB::raw('COALESCE(u_pee.instituidora, u_pe.instituidora, 0) as unidade_instituidora'),
                DB::raw('fn_obter_unidade_hierarquia(COALESCE(pee.unidade_id, pe.unidade_id)) as demandante_hierarquia'),
                DB::raw("COALESCE(pee.descricao, e.nome, '') as entrega_nome"),
                'e.tipo_indicador',
                'aee.categoria_id',
                'cat.nome as categoria_nome',
                'cat.cor as categoria_cor',
            ])
            ->where('aee.usuario_id', $usuarioId)
            ->where('aee.marcado', true);

        if ($unidadeId !== null) {
            $query->whereRaw('COALESCE(pee.unidade_id, pe.unidade_id) = ?', [$unidadeId]);
        }

        if ($categoriaId === 'sem-categoria') {
            $query->whereNull('aee.categoria_id');
        } elseif ($categoriaId !== null) {
            $query->where('aee.categoria_id', $categoriaId);
        }

        if ($unidadeIdsAcessiveis !== null) {
            if ($unidadeIdsAcessiveis === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($q) use ($unidadeIdsAcessiveis): void {
                    $q->whereIn('pe.unidade_id', $unidadeIdsAcessiveis)
                        ->orWhereIn('pee.unidade_id', $unidadeIdsAcessiveis);
                });
            }
        }

        return $query->get();
    }

    /**
     * @param list<string> $unidadeIds
     * @return Collection<int, stdClass>
     */
    public function listUnidadesHierarquia(array $unidadeIds): Collection
    {
        if ($unidadeIds === []) {
            return new Collection();
        }

        return DB::table('unidades')
            ->select(['id', 'nome', 'sigla', 'unidade_pai_id', 'instituidora', 'path'])
            ->whereIn('id', $unidadeIds)
            ->whereNull('deleted_at')
            ->get();
    }
}
