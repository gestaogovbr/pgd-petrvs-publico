<?php

declare(strict_types=1);

namespace App\Repository\PlanoTrabalhoConsolidacao\Eloquent;

use App\DTOs\PlanoTrabalho\PlanoTrabalhoConsolidacaoDataDTO;
use App\Enums\Atribuicao;
use App\Enums\StatusEnum;
use App\Models\Afastamento;
use App\Models\Atividade;
use App\Models\Ocorrencia;
use App\Models\PlanoEntrega;
use App\Models\PlanoTrabalhoConsolidacao;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoTrabalhoConsolidacao\Contracts\PlanoTrabalhoConsolidacaoReadRepositoryContract;
use App\V2\PlanoTrabalho\Consolidacao\PeriodoAvaliativoDispensadoSql;
use App\V2\PlanoTrabalho\DTOs\ResumoConsolidacoesDTO;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class EloquentPlanoTrabalhoConsolidacaoReadRepository extends AbstractEloquentReadRepository implements PlanoTrabalhoConsolidacaoReadRepositoryContract
{
    private const DIAS_TOLERANCIA_CONSOLIDACAO_PADRAO = 10;

    public function __construct(PlanoTrabalhoConsolidacao $model)
    {
        $this->model = $model;
    }

    public function getConsolidacaoData(string $id): ?PlanoTrabalhoConsolidacaoDataDTO
    {
        $consolidacao = $this->findConsolidacaoById($id);

        if ($consolidacao === null) {
            return null;
        }

        $concluido = in_array(
            $consolidacao->status,
            [StatusEnum::CONCLUIDO->value, StatusEnum::AVALIADO->value],
            true
        );

        $planosEntregasIds = array_map(
            static fn ($planoTrabalhoEntrega) => $planoTrabalhoEntrega->planoEntregaEntrega?->plano_entrega_id,
            $consolidacao->planoTrabalho->entregas?->all() ?? [],
        );

        $planosEntregas = PlanoEntrega::whereIn('id', $planosEntregasIds)->get();
        $atividades = $this->getAtividades($consolidacao, $concluido);
        $afastamentos = $this->getAfastamentos($consolidacao, $concluido);
        $ocorrencias = $this->getOcorrencias($consolidacao, $concluido);
        $comparecimentos = $consolidacao->comparecimentos ?? collect();

        return new PlanoTrabalhoConsolidacaoDataDTO(
            planoTrabalho: $consolidacao->planoTrabalho,
            programa: $consolidacao->planoTrabalho?->programa,
            planosEntregas: $planosEntregas,
            atividades: $atividades,
            afastamentos: $afastamentos,
            ocorrencias: $ocorrencias,
            comparecimentos: $comparecimentos,
            status: $consolidacao->status,
            justificativaConclusao: $consolidacao->justificativa_conclusao,
            consolidacao: $consolidacao,
        );
    }

    public function findConsolidacaoById(string $id): ?PlanoTrabalhoConsolidacao
    {
        /** @var PlanoTrabalhoConsolidacao|null */
        return $this->query()->with([
            'comparecimentos.unidade:id,nome,sigla',
            'avaliacao',
            'avaliacoes',
            'planoTrabalho.programa',
            'planoTrabalho.unidade.gestor:id,usuario_id',
            'planoTrabalho.unidade.gestoresSubstitutos:id,usuario_id',
            'planoTrabalho.entregas.entrega',
            'planoTrabalho.entregas.reacoes',
            'planoTrabalho.entregas.planoEntregaEntrega:id,descricao,plano_entrega_id,entrega_id,meta,realizado,progresso_realizado',
            'planoTrabalho.entregas.planoEntregaEntrega.entrega:id,nome,tipo_indicador',
            'planoTrabalho.entregas.planoEntregaEntrega.objetivos.objetivo',
            'planoTrabalho.entregas.planoEntregaEntrega.processos.processo',
        ])->find($id);
    }

    public function findAllByPlanoTrabalhoId(string $planoTrabalhoId): \Illuminate\Database\Eloquent\Collection
    {
        return $this->query()
            ->with([
                'atividades:id,plano_trabalho_consolidacao_id,plano_trabalho_entrega_id,descricao,created_at,updated_at',
                'contribuicoes',
                'contribuicoes.planoTrabalhoEntrega:id,forca_trabalho,descricao',
                'contribuicoes.planoEntregaEntrega:id,descricao,entrega_id,plano_entrega_id',
                'contribuicoes.planoEntregaEntrega.entrega:id,nome',
                'contribuicoes.planoEntregaEntrega.planoEntrega:id,nome,unidade_id',
                'contribuicoes.planoEntregaEntrega.planoEntrega.unidade:id,codigo,sigla,nome',
                'avaliacoes:id,plano_trabalho_consolidacao_id,avaliador_id,data_avaliacao,nota,justificativa,recurso,data_recurso,tipo_avaliacao_nota_id',
                'avaliacoes.avaliador:id,nome',
                'avaliacoes.tipoAvaliacaoNota:id,aprova',
                'afastamentos.afastamento:id,observacoes,data_inicio,data_fim,horas,tipo_motivo_afastamento_id',
                'afastamentos.afastamento.tipoMotivoAfastamento:id,nome,sigla,horas',
                'statusHistorico:id,plano_trabalho_consolidacao_id,codigo,created_at',
            ])
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->orderBy('data_inicio')
            ->get();
    }

    /** @return Collection<int, PlanoTrabalhoConsolidacao> */
    public function findPeriodosByPlanoTrabalhoId(string $planoTrabalhoId): Collection
    {
        /** @var Collection<int, PlanoTrabalhoConsolidacao> $periodos */
        $periodos = $this->query()
            ->select(['id', 'plano_trabalho_id', 'data_inicio', 'data_fim'])
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->orderBy('data_inicio')
            ->get();

        return $periodos;
    }

    public function findAllByPlanoTrabalhoIdAndPeriodo(string $planoTrabalhoId, string $dataInicio, string $dataFim): \Illuminate\Database\Eloquent\Collection
    {
        return $this->query()
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->where('data_inicio', '<=', $dataFim)
            ->where('data_fim', '>=', $dataInicio)
            ->get();
    }

    /**
     * Busca consolidações concluídas pendentes de avaliação.
     *
     * Regras principais:
     * - Considera apenas consolidações com status CONCLUIDO e latestStatus anterior à data de corte.
     * - Para unidades gerenciadas, exclui a consolidação do gestor titular quando o avaliador é gestor substituto.
     * - Para unidades subordinadas, permite apenas planos cujo titular é gestor da unidade.
     *
     * @param array $unidadesGerenciadasIds IDs das unidades gerenciadas pelo usuário.
     * @param array $unidadesSubordinadasIds IDs de unidades subordinadas às gerenciadas.
     * @param string $usuarioId ID do usuário avaliador.
     * @param \DateTimeInterface $dataCorte Data limite para considerar pendência.
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getPendentesAvaliacao(
        array $unidadesGerenciadasIds,
        array $unidadesSubordinadasIds,
        string $usuarioId,
        \DateTimeInterface $dataCorte
    ): \Illuminate\Database\Eloquent\Collection {
        $unidadesGerenciadasIds = array_values(array_unique($unidadesGerenciadasIds));
        $unidadesSubordinadasIds = array_values(array_unique($unidadesSubordinadasIds));

        $pendenciasUnidade = new Collection();
        if ($unidadesGerenciadasIds !== []) {
            $pendenciasUnidade = $this->basePendentesAvaliacaoQuery($dataCorte)
                ->whereHas('planoTrabalho', function ($q) use ($unidadesGerenciadasIds, $usuarioId) {
                    $q->whereIn('unidade_id', $unidadesGerenciadasIds)
                        ->where('usuario_id', '!=', $usuarioId)
                        ->whereNotExists(function ($query) use ($usuarioId) {
                            $this->subqueryChefeSubstitutoNaoAvaliaGestorTitular($query, $usuarioId);
                        });
                })
                ->get();
        }

        $pendenciasSubordinadas = new Collection();
        if ($unidadesSubordinadasIds !== []) {
            $pendenciasSubordinadas = $this->basePendentesAvaliacaoQuery($dataCorte)
                ->whereHas('planoTrabalho', function ($q) use ($unidadesSubordinadasIds, $usuarioId) {
                    $q->whereIn('unidade_id', $unidadesSubordinadasIds)
                        ->where('usuario_id', '!=', $usuarioId)
                        ->whereExists(function ($query) {
                            $this->subqueryPlanoEhDoGestorTitular($query);
                        });
                })
                ->get();
        }

        $merged = $pendenciasUnidade
            ->merge($pendenciasSubordinadas)
            ->unique('id')
            ->values();

        return new Collection($merged->all());
    }


    public function resumoParaArquivamento(
        string $planoTrabalhoId,
        \DateTimeInterface $limiteRecurso,
        ?string $encerradoAt = null
    ): ResumoConsolidacoesDTO {
        // Períodos iniciados após o encerramento antecipado são concluídos pelo próprio encerramento
        // e não podem ser avaliados, portanto não devem contar como pendência para o arquivamento.
        $somentePeriodosVigentes = fn ($query) => $query
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->when($encerradoAt, fn ($q) => $q->where('data_inicio', '<=', $encerradoAt));

        $result = $somentePeriodosVigentes($this->query())
            ->selectRaw('COUNT(CASE WHEN status != ? THEN 1 END) = 0 AS todos_avaliados', [StatusEnum::AVALIADO->value])
            ->selectRaw('COUNT(CASE WHEN status IN (?, ?) THEN 1 END) > 0 AS possui_pendencias', [StatusEnum::INCLUIDO->value, StatusEnum::CONCLUIDO->value])
            ->toBase()
            ->first();

        $avaliacaoRecente = $somentePeriodosVigentes($this->query())
            ->whereHas('avaliacoes', fn ($q) => $q->where('data_avaliacao', '>', $limiteRecurso))
            ->exists();

        $isAguardandoReavaliacao = $somentePeriodosVigentes($this->query())
            ->where('status', StatusEnum::CONCLUIDO->value)
            ->whereHas('avaliacoes', fn ($q) => $q->whereNotNull('recurso'))
            ->has('avaliacoes', '=', 1)
            ->exists();

        return new ResumoConsolidacoesDTO(
            todosAvaliados: (bool) $result->todos_avaliados,
            avaliacaoRecente: $avaliacaoRecente,
            possuiPendencias: (bool) $result->possui_pendencias,
            isAguardandoReavaliacao: $isAguardandoReavaliacao,
        );
    }

    public function possuiConsolidacaoFinalizadaPorPlano(string $planoTrabalhoId): bool
    {
        return $this->query()
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->whereIn('status', [StatusEnum::CONCLUIDO->value, StatusEnum::AVALIADO->value])
            ->exists();
    }

    public function possuiPeriodoAberto(string $planoTrabalhoId): bool
    {
        return $this->query()
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->where('status', StatusEnum::INCLUIDO->value)
            ->exists();
    }

    public function findAvaliadasComPrazoRecurso(string $usuarioId, int $prazoDias): Collection
    {
        return $this->query()
            ->with([
                'avaliacoes.tipoAvaliacaoNota:id,descricao,aprova',
                'planoTrabalho.programa:id,nome',
                'planoTrabalho.unidade:id,nome,sigla',
            ])
            ->whereHas('planoTrabalho', fn ($q) => $q->where('usuario_id', $usuarioId))
            ->where('status', StatusEnum::AVALIADO->value)
            ->has('avaliacoes', '=', 1)
            ->whereHas('avaliacoes', fn ($q) => $q
                ->whereNull('recurso')
                ->where('data_avaliacao', '>=', now()->subDays($prazoDias))
                ->whereHas('tipoAvaliacaoNota', fn ($n) => $n->where('aprova', 0))
            )
            ->get();
    }

    private function basePendentesAvaliacaoQuery(\DateTimeInterface $dataCorte): \Illuminate\Database\Eloquent\Builder
    {
        $query = $this->query()
            ->with(['planoTrabalho:id,unidade_id,usuario_id,numero', 'planoTrabalho.usuario:id,nome,apelido,nome_social,url_foto'])
            ->where('status', StatusEnum::CONCLUIDO->value)
            ->whereHas('latestStatus', function ($q) use ($dataCorte) {
                $q->where('codigo', StatusEnum::CONCLUIDO->value)
                    ->where('created_at', '<', $dataCorte);
            });

        PeriodoAvaliativoDispensadoSql::excluirDispensados($query);

        return $query;
    }

    private function subqueryChefeSubstitutoNaoAvaliaGestorTitular(\Illuminate\Database\Query\Builder $query, string $usuarioId): void
    {
        $query->select(DB::raw(1))
            ->from('unidades_integrantes as ui_t')
            ->join('unidades_integrantes_atribuicoes as uia_t', function ($join) {
                $join->on('uia_t.unidade_integrante_id', '=', 'ui_t.id')
                    ->whereNull('uia_t.deleted_at');
            })
            ->join('unidades_integrantes as ui_s', function ($join) use ($usuarioId) {
                $join->on('ui_s.unidade_id', '=', 'ui_t.unidade_id')
                    ->where('ui_s.usuario_id', '=', $usuarioId)
                    ->whereNull('ui_s.deleted_at');
            })
            ->join('unidades_integrantes_atribuicoes as uia_s', function ($join) {
                $join->on('uia_s.unidade_integrante_id', '=', 'ui_s.id')
                    ->whereNull('uia_s.deleted_at');
            })
            ->where('uia_t.atribuicao', Atribuicao::GESTOR->value)
            ->where('uia_s.atribuicao', Atribuicao::GESTOR_SUBSTITUTO->value)
            ->whereColumn('ui_t.unidade_id', 'planos_trabalhos.unidade_id')
            ->whereColumn('ui_t.usuario_id', 'planos_trabalhos.usuario_id')
            ->whereNull('ui_t.deleted_at');
    }

    private function subqueryPlanoEhDoGestorTitular(\Illuminate\Database\Query\Builder $query): void
    {
        $query->select(DB::raw(1))
            ->from('unidades_integrantes as ui_t')
            ->join('unidades_integrantes_atribuicoes as uia_t', function ($join) {
                $join->on('uia_t.unidade_integrante_id', '=', 'ui_t.id')
                    ->whereNull('uia_t.deleted_at');
            })
            ->where('uia_t.atribuicao', Atribuicao::GESTOR->value)
            ->whereColumn('ui_t.unidade_id', 'planos_trabalhos.unidade_id')
            ->whereColumn('ui_t.usuario_id', 'planos_trabalhos.usuario_id')
            ->whereNull('ui_t.deleted_at');
    }

    private function getAtividades(PlanoTrabalhoConsolidacao $consolidacao, bool $concluido): Collection
    {
        $query = Atividade::with([
            'demandante',
            'usuario',
            'tipoAtividade',
            'pausas' => static fn ($relacao) => $relacao->withTrashed(),
            'tarefas' => static fn ($relacao) => $relacao->withTrashed(),
            'tarefas.tipoTarefa:id,nome',
            'comentarios' => static fn ($relacao) => $relacao->withTrashed(),
            'comentarios.usuario:id,nome,apelido,nome_social',
            'reacoes.usuario:id,nome,apelido,nome_social',
        ]);

        if ($concluido) {
            return $query
                ->withTrashed()
                ->whereHas('consolidacoes', static fn ($relacao) => $relacao
                    ->where('plano_trabalho_consolidacao_id', $consolidacao->id)
                    ->where('data_conclusao', $consolidacao->data_conclusao))
                ->get();
        }

        return $query
            ->where('data_estipulada_entrega', '>=', $consolidacao->data_inicio)
            ->where('data_distribuicao', '<=', $consolidacao->data_fim)
            ->where('usuario_id', $consolidacao->planoTrabalho->usuario_id)
            ->get();
    }

    private function getAfastamentos(PlanoTrabalhoConsolidacao $consolidacao, bool $concluido): Collection
    {
        $query = Afastamento::with(['tipoMotivoAfastamento']);

        if ($concluido) {
            return $query
                ->withTrashed()
                ->whereHas('consolidacoes', static fn ($relacao) => $relacao
                    ->where('plano_trabalho_consolidacao_id', $consolidacao->id)
                    ->where('data_conclusao', $consolidacao->data_conclusao))
                ->get();
        }

        return $query
            ->where('data_fim', '>=', $consolidacao->data_inicio)
            ->where('data_inicio', '<=', $consolidacao->data_fim)
            ->where('usuario_id', $consolidacao->planoTrabalho->usuario_id)
            ->get();
    }

    private function getOcorrencias(PlanoTrabalhoConsolidacao $consolidacao, bool $concluido): Collection
    {
        $query = Ocorrencia::with(['usuario']);

        if ($concluido) {
            return $query
                ->withTrashed()
                ->whereHas('consolidacoes', static fn ($relacao) => $relacao
                    ->where('plano_trabalho_consolidacao_id', $consolidacao->id)
                    ->where('data_conclusao', $consolidacao->data_conclusao))
                ->get();
        }

        return $query
            ->where('data_fim', '>=', $consolidacao->data_inicio)
            ->where('data_inicio', '<=', $consolidacao->data_fim)
            ->where('usuario_id', $consolidacao->planoTrabalho->usuario_id)
            ->where(static fn ($relacao) => $relacao
                ->whereNull('plano_trabalho_id')
                ->orWhere('plano_trabalho_id', '=', $consolidacao->planoTrabalho->id))
            ->get();
    }

    private const PRAZO_CANCELAMENTO_AVALIACAO_DIAS = 20;

    public function findConsolidacoesParaImpactoDispensa(string $usuarioId, string $dataInicio, string $dataFim): \Illuminate\Support\Collection
    {
        $prazoDias = self::PRAZO_CANCELAMENTO_AVALIACAO_DIAS;

        return DB::table('planos_trabalhos_consolidacoes as c')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'c.plano_trabalho_id')
            ->where('pt.usuario_id', $usuarioId)
            ->whereIn('pt.status', [StatusEnum::ATIVO->value, StatusEnum::CONCLUIDO->value])
            ->whereNull('pt.deleted_at')
            ->whereNull('c.deleted_at')
            ->where('c.data_fim', '>=', $dataInicio)
            ->where('c.data_inicio', '<=', $dataFim)
            ->select([
                'c.id as cons_id',
                'c.data_inicio as cons_data_inicio',
                'c.data_fim as cons_data_fim',
                'c.plano_trabalho_id',
                'pt.status as pt_status',
                'pt.data_inicio as pt_data_inicio',
                'pt.data_fim as pt_data_fim',
                DB::raw('EXISTS(SELECT 1 FROM atividades a WHERE a.plano_trabalho_consolidacao_id = c.id AND a.deleted_at IS NULL) as has_atividade'),
                DB::raw('EXISTS(SELECT 1 FROM avaliacoes av WHERE av.plano_trabalho_consolidacao_id = c.id AND av.recurso IS NOT NULL AND av.deleted_at IS NULL) as has_recurso'),
                DB::raw("EXISTS(SELECT 1 FROM avaliacoes av2 WHERE av2.plano_trabalho_consolidacao_id = c.id AND av2.deleted_at IS NULL AND av2.data_avaliacao < DATE_SUB(NOW(), INTERVAL {$prazoDias} DAY)) as is_prazo_avaliacao_terminado"),
            ])
            ->orderByRaw("FIELD(pt.status, ?, ?)", [StatusEnum::CONCLUIDO->value, StatusEnum::ATIVO->value])
            ->orderBy('c.data_inicio')
            ->get();
    }

    public function findConsolidacoesVigentes(string $planoTrabalhoId, ?string $encerradoAt): Collection
    {
        return $this->query()
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->when($encerradoAt, fn ($q) => $q->where('data_inicio', '<=', $encerradoAt))
            ->orderBy('data_inicio')
            ->get();
    }

    public function countConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds): int
    {
        return $this->baseConsolidacoesAtrasadasQuery($usuarioId, $unidadesIds)->count();
    }

    /**
     * @param string[] $unidadesIds
     * @return string[]
     */
    public function idsPlanosComConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds): array
    {
        return $this->baseConsolidacoesAtrasadasQuery($usuarioId, $unidadesIds)
            ->select('plano_trabalho_id')
            ->distinct()
            ->pluck('plano_trabalho_id')
            ->all();
    }

    /**
     * Retorna, paginados, os Planos de Trabalho que possuem consolidações (registros de
     * execução) em atraso — mesmo critério de countConsolidacoesAtrasadas, garantindo
     * consistência entre o contador e a listagem.
     *
     * @param string[] $unidadesIds
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<\App\Models\PlanoTrabalho>
     */
    public function buscarPlanosComConsolidacoesAtrasadas(
        string $usuarioId,
        array $unidadesIds,
        int $page = 1,
        int $perPage = 15,
        ?string $orderBy = null,
        ?string $orderDir = null
    ): \Illuminate\Contracts\Pagination\LengthAwarePaginator {
        $planoIds = $this->idsPlanosComConsolidacoesAtrasadas($usuarioId, $unidadesIds);

        $query = \App\Models\PlanoTrabalho::query()
            ->whereIn('id', $planoIds)
            ->with(['usuario:id,nome,nome_social', 'unidade:id,nome,sigla,unidade_pai_id', 'programa:id,nome']);

        $dir = $orderDir === 'desc' ? 'desc' : 'asc';
        if ($orderBy === 'numero') {
            $query->orderBy('numero', $dir);
        } elseif ($orderBy === 'usuario_nome') {
            $query->join('usuarios', 'usuarios.id', '=', 'planos_trabalhos.usuario_id')
                ->orderBy('usuarios.nome', $dir)
                ->select('planos_trabalhos.*');
        } else {
            $query->orderByDesc('updated_at');
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * Query base das consolidações em atraso: status INCLUIDO, do PT do usuário (ATIVO/
     * CONCLUIDO/AVALIADO), com data_fim vencida além da tolerância do programa.
     *
     * @param string[] $unidadesIds
     */
    private function baseConsolidacoesAtrasadasQuery(string $usuarioId, array $unidadesIds): \Illuminate\Database\Eloquent\Builder
    {
        return $this->query()
            ->where('status', StatusEnum::INCLUIDO->value)
            ->whereHas('planoTrabalho', function ($query) use ($usuarioId, $unidadesIds) {
                $query->where('usuario_id', $usuarioId)
                    ->whereIn('status', [
                        StatusEnum::ATIVO->value,
                        StatusEnum::CONCLUIDO->value,
                        StatusEnum::AVALIADO->value,
                    ]);

                if ($unidadesIds !== []) {
                    $query->whereIn('unidade_id', $unidadesIds);
                }
            })
            ->whereRaw(
                'data_fim < DATE_SUB(NOW(), INTERVAL COALESCE(('
                . 'SELECT p.dias_tolerancia_consolidacao FROM programas p '
                . 'INNER JOIN planos_trabalhos pt ON pt.programa_id = p.id '
                . 'WHERE pt.id = planos_trabalhos_consolidacoes.plano_trabalho_id'
                . ' AND pt.deleted_at IS NULL'
                . '), ?) DAY)',
                [self::DIAS_TOLERANCIA_CONSOLIDACAO_PADRAO]
            );
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlanoTrabalhoConsolidacao> */
    public function findFuturasIncluidas(string $planoTrabalhoId, string $dataEncerramento): \Illuminate\Database\Eloquent\Collection
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlanoTrabalhoConsolidacao> */
        return $this->query()
            ->where('plano_trabalho_id', $planoTrabalhoId)
            ->where('data_inicio', '>', $dataEncerramento)
            ->get();
    }
}
