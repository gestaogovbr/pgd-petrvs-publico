<?php

declare(strict_types=1);

namespace App\Repository\AcompanhamentoEspecial\Eloquent;

use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;
use App\Repository\AcompanhamentoEspecial\Contracts\AcompanhamentoEspecialReadRepositoryContract;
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
            ->leftJoin('usuarios as pf', 'pf.id', '=', 'pee.ponto_focal_id')
            ->select([
                'pee.id',
                DB::raw('COALESCE(pee.unidade_id, pe.unidade_id) as unidade_id'),
                'pee.data_inicio',
                'pee.data_fim',
                'pee.meta',
                'pee.realizado',
                'pee.progresso_inicio',
                'pee.repeticao_ativa',
                'pee.situacao',
                'pee.entrega_pai_id',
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
                DB::raw('COALESCE(pf.nome_social, pf.nome) as ponto_focal_nome'),
                'aee.categoria_id',
                'cat.nome as categoria_nome',
                'cat.cor as categoria_cor',
            ])
            ->selectRaw('(SELECT COALESCE(SUM(pt.carga_horaria * pte.forca_trabalho / 100), 0)
                FROM planos_trabalhos_entregas pte
                JOIN planos_trabalhos pt ON pt.id = pte.plano_trabalho_id
                WHERE pte.plano_entrega_entrega_id = pee.id AND pte.deleted_at IS NULL AND pt.deleted_at IS NULL) as esforco_planejado')
            ->selectRaw('(SELECT COALESCE(SUM(pt.carga_horaria * pte.esforco_executado / 100), 0)
                FROM planos_trabalhos_entregas pte
                JOIN planos_trabalhos pt ON pt.id = pte.plano_trabalho_id
                WHERE pte.plano_entrega_entrega_id = pee.id AND pte.deleted_at IS NULL AND pt.deleted_at IS NULL) as esforco_realizado')
            ->selectRaw('EXISTS(SELECT 1 FROM planos_entregas_entregas_objetivos peo
                WHERE peo.entrega_id = pee.id AND peo.deleted_at IS NULL) as vinculo_planejamento')
            ->selectRaw('EXISTS(SELECT 1 FROM planos_entregas_entregas_processos pep
                WHERE pep.entrega_id = pee.id AND pep.deleted_at IS NULL) as vinculo_cadeia_valor')
            ->selectRaw('EXISTS(SELECT 1 FROM planos_entregas_entregas filhas
                WHERE filhas.entrega_pai_id = pee.id AND filhas.deleted_at IS NULL) as vinculo_entrega_subordinada')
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

    /**
     * @param list<string> $entregaIds
     * @return array<string, list<array{nome: string}>>
     */
    public function participantesPorEntregas(array $entregaIds): array
    {
        if ($entregaIds === []) {
            return [];
        }

        $rows = DB::table('planos_trabalhos_entregas as pte')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->join('usuarios as u', 'u.id', '=', 'pt.usuario_id')
            ->whereIn('pte.plano_entrega_entrega_id', $entregaIds)
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->orderBy('u.nome')
            ->select('pte.plano_entrega_entrega_id as entrega_id', DB::raw('COALESCE(u.nome_social, u.nome) as nome'))
            ->distinct()
            ->get();

        $mapa = [];
        foreach ($rows as $r) {
            $mapa[(string) $r->entrega_id][] = ['nome' => (string) $r->nome];
        }

        return $mapa;
    }
}
