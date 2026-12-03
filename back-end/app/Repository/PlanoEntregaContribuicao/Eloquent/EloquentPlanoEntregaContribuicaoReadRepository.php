<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaContribuicao\Eloquent;

use App\Enums\StatusEnum;
use App\Enums\UsuarioSituacaoSiape;
use App\Models\PlanoEntregaContribuicao;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaContribuicao\Contracts\PlanoEntregaContribuicaoReadRepositoryContract;
use Illuminate\Support\Facades\DB;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaContribuicao>
 */
class EloquentPlanoEntregaContribuicaoReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaContribuicaoReadRepositoryContract
{
    public function __construct(PlanoEntregaContribuicao $model)
    {
        $this->model = $model;
    }

    public function matrizPorPlano(string $planoEntregaId): array
    {
        $rows = DB::table('planos_entregas_contribuicoes')
            ->where('plano_entrega_id', $planoEntregaId)
            ->whereNull('deleted_at')
            ->select('plano_entrega_entrega_id', 'usuario_id', 'percentual')
            ->get();

        $matriz = [];
        foreach ($rows as $row) {
            $matriz[$row->plano_entrega_entrega_id][$row->usuario_id] = (float) $row->percentual;
        }

        return $matriz;
    }

    public function disponiveisParaParticipante(string $usuarioId, string $unidadeId, string $planoInicio, string $planoFim): array
    {
        $rows = DB::table('planos_entregas_contribuicoes as pec')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pec.plano_entrega_id')
            ->join('planos_entregas_entregas as pee', 'pee.id', '=', 'pec.plano_entrega_entrega_id')
            ->where('pec.usuario_id', $usuarioId)
            ->where('pe.unidade_id', $unidadeId)
            // RN25: só contribuições de Plano de Entregas Em execução (ATIVO)
            // ficam disponíveis ao PT (toggle e criação das entregas).
            ->where('pe.status', StatusEnum::ATIVO->value)
            ->whereNull('pec.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereNull('pee.deleted_at')
            // #2461: só entregas com interseção de período com a vigência do PT,
            // espelhando PlanoTrabalhoEntregaStoreValidator::validarIntersecaoPeriodo.
            ->where('pee.data_inicio', '<=', $planoFim)
            ->where(function ($query) use ($planoInicio) {
                $query->whereNull('pee.data_fim')
                    ->orWhere('pee.data_fim', '>=', $planoInicio);
            })
            ->orderBy('pee.data_inicio')
            ->select('pec.plano_entrega_entrega_id', 'pee.descricao', 'pec.percentual')
            ->get();

        return $rows->map(fn ($row) => [
            'plano_entrega_entrega_id' => $row->plano_entrega_entrega_id,
            'descricao' => $row->descricao,
            'percentual' => (float) $row->percentual,
        ])->all();
    }

    public function participantesDaUnidade(string $unidadeId): array
    {
        $rows = DB::table('unidades_integrantes as ui')
            ->join('unidades_integrantes_atribuicoes as uia', 'uia.unidade_integrante_id', '=', 'ui.id')
            ->join('usuarios as u', 'u.id', '=', 'ui.usuario_id')
            ->where('ui.unidade_id', $unidadeId)
            ->whereIn('uia.atribuicao', ['LOTADO', 'COLABORADOR'])
            ->where('u.participa_pgd', 'sim')
            ->where('u.situacao_siape', '!=', UsuarioSituacaoSiape::INATIVO->value)
            ->whereNull('ui.deleted_at')
            ->whereNull('uia.deleted_at')
            ->whereNull('u.deleted_at')
            ->orderBy('nome_exibicao')
            ->select('u.id', DB::raw('COALESCE(u.nome_social, u.nome) AS nome_exibicao'))
            ->distinct()
            ->get();

        return $rows->map(fn ($row) => [
            'id' => $row->id,
            'nome' => $row->nome_exibicao,
        ])->all();
    }
}
