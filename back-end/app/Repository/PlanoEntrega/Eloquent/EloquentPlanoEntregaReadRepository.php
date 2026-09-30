<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntrega\Eloquent;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Enums\StatusEnum;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntrega\Contracts\PlanoEntregaReadRepositoryContract;
use App\Support\DatabaseCapabilities;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\DTOs\AvaliacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\HomologacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\RegistroExecucaoAtrasoPEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\VigentesPEBuscaDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator as LengthAwarePaginatorConcrete;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntrega>
 */
class EloquentPlanoEntregaReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaReadRepositoryContract
{
    private const DIAS_PENDENCIA_PROGRESSO = 31;
    private const PLANO_ENTREGA_ID_COLUMN = 'planos_entregas_entregas.plano_entrega_id';
    private const PLANO_ENTREGA_PK_COLUMN = 'planos_entregas_entregas.id';
    private const PROGRESSOS_TABLE = 'planos_entregas_entregas_progressos';
    private const PROGRESSO_FK_COLUMN = 'planos_entregas_entregas_progressos.plano_entrega_entrega_id';
    private const TOTAL_SEM_PROGRESSO_ALIAS = 'total_sem_progresso';
    private const PLANO_ENTREGA_SELECT_FIELDS = ['id', 'numero', 'nome'];

    public function __construct(PlanoEntrega $model)
    {
        $this->model = $model;
    }

    public function findById(string|int $id): ?PlanoEntrega
    {
        /** @var PlanoEntrega|null */
        return parent::findById($id);
    }

    public function findOneParaEnvio(string|int $id): ?PlanoEntrega
    {
        /** @var PlanoEntrega|null */
        return $this->model->newQuery()
            ->with([
                'programa',
                'programa.unidade',
                'unidade',
                'entregas',
                'entregas.unidade',
            ])
            ->find($id);
    }

    public function findAllParaEnvio(int $chunkSize, callable $onChunk): void
    {
        DB::table('planos_entregas')
            ->whereNull('planos_entregas.deleted_at')
            ->whereIn('planos_entregas.status', StatusEnum::permitemEnvioPlanoEntrega())
            ->select('planos_entregas.id')
            ->orderBy('planos_entregas.id')
            ->chunkById($chunkSize, function (SupportCollection $planosEntrega) use ($onChunk): void {
                $onChunk($planosEntrega);
            });
    }

    public function getPlanosEntregaAvaliacao(array $unidadesIds, ?string $criadosApos = null): Collection
    {
        return $this->baseAvaliacaoQuery($unidadesIds, $criadosApos)->get();
    }

    /**
     * Lista paginada de PEs em avaliação pendente — mesmo critério de
     * countPlanosEntregaAvaliacao/getPlanosEntregaAvaliacao (consistência card x listagem).
     */
    public function paginatePlanosEntregaAvaliacao(AvaliacaoPendentePEBuscaDTO $busca): LengthAwarePaginator
    {
        if ($busca->unidadesIds === []) {
            return new LengthAwarePaginatorConcrete([], 0, $busca->perPage, $busca->page);
        }

        return $this->baseAvaliacaoQuery($busca->unidadesIds, $busca->criadosApos)
            ->with(['unidade:id,sigla,nome', 'programa:id,nome'])
            ->orderBy('numero')
            ->paginate(perPage: $busca->perPage, page: $busca->page);
    }

    /**
     * @param string[] $unidadesIds
     */
    private function baseAvaliacaoQuery(array $unidadesIds, ?string $criadosApos): Builder
    {
        $query = $this->query()
            ->where('status', StatusEnum::CONCLUIDO->value)
            ->whereIn('unidade_id', $unidadesIds)
            ->with(['unidade:id,sigla,nome']);

        if ($criadosApos !== null) {
            $query->where('created_at', '>', $criadosApos);
        }

        return $query;
    }

    public function getPlanosEntregaHomologacao(array $unidadesIds): Collection
    {
        return $this->baseHomologacaoQuery($unidadesIds)->get();
    }

    /**
     * Lista paginada de PEs aguardando homologação — mesmo critério de
     * countPlanosEntregaHomologacao/getPlanosEntregaHomologacao (consistência card x listagem).
     */
    public function paginatePlanosEntregaHomologacao(HomologacaoPendentePEBuscaDTO $busca): LengthAwarePaginator
    {
        if ($busca->unidadesIds === []) {
            return new LengthAwarePaginatorConcrete([], 0, $busca->perPage, $busca->page);
        }

        return $this->baseHomologacaoQuery($busca->unidadesIds)
            ->with(['programa:id,nome'])
            ->orderBy('numero')
            ->paginate(perPage: $busca->perPage, page: $busca->page);
    }

    /**
     * @param string[] $unidadesIds
     */
    private function baseHomologacaoQuery(array $unidadesIds): Builder
    {
        return $this->query()
            ->where('status', StatusEnum::HOMOLOGANDO->value)
            ->whereIn('unidade_id', $unidadesIds)
            ->with(['unidade:id,sigla,nome']);
    }

    public function getEntregasPlanoEntregaHomologacao(array $unidadesIds): Collection
    {
        return PlanoEntregaEntrega::where('homologado', false)
            ->where('realizado', '>', 0)
            ->whereHas('planoEntrega', function($q) use ($unidadesIds) {
                $q->whereIn('unidade_id', $unidadesIds)
                  ->where('status', StatusEnum::ATIVO->value);
            })
            ->with(['planoEntrega.unidade:id,sigla,nome', 'entrega:id,nome'])
            ->get();
    }

    public function getEntregasPlanoEntregaExecucao(array $unidadesIds, ?string $planoEntregaCriadoApos = null): Collection
    {
        return PlanoEntregaEntrega::query()
            ->whereHas('planoEntrega.unidade', fn ($query) => $query->whereIn('id', $unidadesIds))
            ->tap(fn ($query) => $this->aplicarEntregaSemProgresso($query))
            ->whereHas('planoEntrega', static function ($query) use ($planoEntregaCriadoApos): void {
                $query
                    ->where('status', StatusEnum::CONCLUIDO->value)
                    ->where('data_fim', '<=', now()->subDays(self::DIAS_PENDENCIA_PROGRESSO));

                if ($planoEntregaCriadoApos !== null) {
                    $query->where('created_at', '>', $planoEntregaCriadoApos);
                }
            })
            ->selectRaw(
                self::PLANO_ENTREGA_ID_COLUMN . ', COUNT(*) as ' . self::TOTAL_SEM_PROGRESSO_ALIAS
            )
            ->groupBy(self::PLANO_ENTREGA_ID_COLUMN)
            ->with([
                'planoEntrega' => static fn ($query) => $query->select(self::PLANO_ENTREGA_SELECT_FIELDS),
            ])
            ->get();
    }

    public function findAllByUnidadeId(string $unidadeId, ?string $dataInicio = null, ?string $dataFim = null): Collection
    {
        $query = $this->query()
            ->where('unidade_id', $unidadeId)
            ->select('id', 'nome', 'numero', 'status', 'data_inicio', 'data_fim');

        if ($dataInicio !== null) {
            $query->where('data_fim', '>=', $dataInicio);
        }

        if ($dataFim !== null) {
            $query->where('data_inicio', '<=', $dataFim);
        }

        return $query->orderBy('data_inicio', 'desc')->get();
    }

    public function findAllEntregasByPlanoId(string $planoEntregaId): Collection
    {
        return PlanoEntregaEntrega::where('plano_entrega_id', $planoEntregaId)
            ->select('id', 'plano_entrega_id', 'entrega_id', 'descricao', 'descricao_entrega')
            ->with(['entrega:id,nome'])
            ->get();
    }

    public function findEntregaById(string $entregaId): ?PlanoEntregaEntrega
    {
        return PlanoEntregaEntrega::find($entregaId);
    }

    public function buscarPlanosEntregaListagem(PlanoEntregaIndexDTO $filtro): LengthAwarePaginator
    {
        $query = PlanoEntrega::query()
            ->select(
                'planos_entregas.id',
                'planos_entregas.numero',
                'planos_entregas.nome',
                'planos_entregas.unidade_id',
                'planos_entregas.programa_id',
                'planos_entregas.data_inicio',
                'planos_entregas.data_fim',
                'planos_entregas.data_arquivamento',
                'planos_entregas.status',
            )
            ->withCount('entregas')
            ->with(['unidade:id,nome,sigla', 'programa:id,nome']);

        if (!$filtro->arquivados) {
            $query->whereNull('data_arquivamento');
        }

        if ($filtro->unidadesId !== null) {
            $query->whereIn('unidade_id', $filtro->unidadesId);
        }

        if ($filtro->dataInicio !== null) {
            $query->where('data_fim', '>=', $filtro->dataInicio);
        }

        if ($filtro->dataFim !== null) {
            $query->where('data_inicio', '<=', $filtro->dataFim);
        }

        if ($filtro->numero !== null) {
            $query->where('numero', $filtro->numero);
        }

        if ($filtro->nome !== null && $filtro->nome !== '') {
            $this->aplicarFiltroPorNome($query, $filtro->nome);
        }

        if ($filtro->status !== null) {
            $query->where('status', $filtro->status);
        }

        if ($filtro->vigentes) {
            $today = today();
            $query->where('data_inicio', '<=', $today)
                  ->where('data_fim', '>=', $today);
        }

        if ($filtro->orderBy === 'numero') {
            $query->orderBy('numero', $filtro->orderDir ?? 'asc');
        } elseif ($filtro->orderBy === 'nome') {
            $query->orderBy('nome', $filtro->orderDir ?? 'asc');
        } else {
            $query->orderBy('data_inicio', 'desc');
        }

        return $query->paginate(perPage: $filtro->perPage, page: $filtro->page);
    }

    private function aplicarFiltroPorNome(Builder $query, string $nome): void
    {
        if (DatabaseCapabilities::existeIndiceFullText('planos_entregas', 'ft_planos_entregas_nome')) {
            $query->whereFullText('nome', $nome);
            return;
        }

        $query->where('nome', 'LIKE', '%' . $nome . '%');
    }

    public function esforcoTotalPorPlanosEntrega(array $planosEntregaIds): array
    {
        if (empty($planosEntregaIds)) {
            return [];
        }

        $results = DB::table('planos_entregas_entregas as pee')
            ->join('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->whereIn('pee.plano_entrega_id', $planosEntregaIds)
            ->whereNull('pee.deleted_at')
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->groupBy('pee.plano_entrega_id')
            ->select(
                'pee.plano_entrega_id',
                DB::raw('SUM(pt.carga_horaria * pte.forca_trabalho / 100) as esforco_total')
            )
            ->get();

        $map = [];
        foreach ($results as $row) {
            $map[$row->plano_entrega_id] = (float) $row->esforco_total;
        }

        return $map;
    }

    /**
     * Calcula o esforço realizado (soma de carga_horaria * esforco_executado / 100) por PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, float> [plano_entrega_id => esforco_realizado]
     */
    public function esforcoRealizadoPorPlanosEntrega(array $planosEntregaIds): array
    {
        if (empty($planosEntregaIds)) {
            return [];
        }

        $results = DB::table('planos_entregas_entregas as pee')
            ->join('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->whereIn('pee.plano_entrega_id', $planosEntregaIds)
            ->whereNull('pee.deleted_at')
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->groupBy('pee.plano_entrega_id')
            ->select(
                'pee.plano_entrega_id',
                DB::raw('SUM(pt.carga_horaria * pte.esforco_executado / 100) as esforco_realizado')
            )
            ->get();

        $map = [];
        foreach ($results as $row) {
            $map[$row->plano_entrega_id] = (float) $row->esforco_realizado;
        }

        return $map;
    }

    /**
     * Conta participantes distintos por PE, separados entre própria unidade e outras.
     * Própria unidade: usuário tem atribuição LOTADO na unidade do PE.
     * Outras unidades: usuário NÃO tem atribuição LOTADO na unidade do PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, array{propria_unidade: int, outras_unidades: int}>
     */
    public function participantesPorPlanosEntrega(array $planosEntregaIds): array
    {
        if (empty($planosEntregaIds)) {
            return [];
        }

        $results = DB::table('planos_entregas_entregas as pee')
            ->join('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->leftJoin('unidades_integrantes as ui', function ($join) {
                $join->on('ui.usuario_id', '=', 'pt.usuario_id')
                    ->on('ui.unidade_id', '=', 'pe.unidade_id')
                    ->whereNull('ui.deleted_at');
            })
            ->leftJoin('unidades_integrantes_atribuicoes as uia', function ($join) {
                $join->on('uia.unidade_integrante_id', '=', 'ui.id')
                    ->where('uia.atribuicao', '=', 'LOTADO')
                    ->whereNull('uia.deleted_at');
            })
            ->whereIn('pee.plano_entrega_id', $planosEntregaIds)
            ->whereNull('pee.deleted_at')
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->groupBy('pee.plano_entrega_id')
            ->select(
                'pee.plano_entrega_id',
                DB::raw('COUNT(DISTINCT CASE WHEN uia.id IS NOT NULL THEN pt.usuario_id END) as propria_unidade'),
                DB::raw('COUNT(DISTINCT CASE WHEN uia.id IS NULL THEN pt.usuario_id END) as outras_unidades')
            )
            ->get();

        $map = [];
        foreach ($results as $row) {
            $map[$row->plano_entrega_id] = [
                'propria_unidade' => (int) $row->propria_unidade,
                'outras_unidades' => (int) $row->outras_unidades,
            ];
        }

        return $map;
    }

    /**
     * Conta planos de trabalho distintos vinculados a cada PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, int>
     */
    public function planosTrabalhoCountPorPlanosEntrega(array $planosEntregaIds): array
    {
        if (empty($planosEntregaIds)) {
            return [];
        }

        $results = DB::table('planos_entregas_entregas as pee')
            ->join('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->whereIn('pee.plano_entrega_id', $planosEntregaIds)
            ->whereNull('pee.deleted_at')
            ->whereNull('pte.deleted_at')
            ->groupBy('pee.plano_entrega_id')
            ->select(
                'pee.plano_entrega_id',
                DB::raw('COUNT(DISTINCT pte.plano_trabalho_id) as total_planos_trabalho')
            )
            ->get();

        $map = [];
        foreach ($results as $row) {
            $map[$row->plano_entrega_id] = (int) $row->total_planos_trabalho;
        }

        return $map;
    }

    /**
     * Calcula a média do alcance das metas por PE.
     * Fórmula: AVG(progresso_realizado) das entregas do PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, float> [plano_entrega_id => media_percentual]
     */
    public function mediaAlcanceMetasPorPlanosEntrega(array $planosEntregaIds): array
    {
        if (empty($planosEntregaIds)) {
            return [];
        }

        $results = DB::table('planos_entregas_entregas as pee')
            ->whereIn('pee.plano_entrega_id', $planosEntregaIds)
            ->whereNull('pee.deleted_at')
            ->groupBy('pee.plano_entrega_id')
            ->select(
                'pee.plano_entrega_id',
                DB::raw('AVG(pee.progresso_realizado) as media_alcance')
            )
            ->get();

        $map = [];
        foreach ($results as $row) {
            $map[$row->plano_entrega_id] = round((float) $row->media_alcance, 1);
        }

        return $map;
    }

    public function countPlanosEntregaHomologacao(array $unidadesIds): int
    {
        if ($unidadesIds === []) {
            return 0;
        }

        return $this->baseHomologacaoQuery($unidadesIds)->count();
    }

    public function countPlanosEntregaAvaliacao(array $unidadesIds, ?string $criadosApos = null): int
    {
        if ($unidadesIds === []) {
            return 0;
        }

        return $this->baseAvaliacaoQuery($unidadesIds, $criadosApos)->count();
    }

    public function countEntregasSemProgresso(array $unidadesIds, ?string $planoEntregaCriadoApos = null): int
    {
        if ($unidadesIds === []) {
            return 0;
        }

        return $this->entregasSemProgressoAtrasadasQuery($unidadesIds, $planoEntregaCriadoApos)->count();
    }

    /**
     * Lista paginada de PEs com pelo menos uma entrega/RE em atraso.
     * O card conta as entregas (countEntregasSemProgresso); esta listagem mostra os PEs
     * que as contêm, sobre o mesmo critério de atraso/sem-progresso.
     */
    public function paginatePlanosEntregaComRegistroAtraso(RegistroExecucaoAtrasoPEBuscaDTO $busca): LengthAwarePaginator
    {
        if ($busca->unidadesIds === []) {
            return new LengthAwarePaginatorConcrete([], 0, $busca->perPage, $busca->page);
        }

        return $this->basePlanosEntregaComRegistroAtrasoQuery($busca)
            ->with(['unidade:id,sigla,nome', 'programa:id,nome'])
            ->orderBy('numero')
            ->paginate(perPage: $busca->perPage, page: $busca->page);
    }

    /**
     * Lista paginada de PEs VIGENTES do usuário: status ATIVO e período (data_inicio..data_fim)
     * contendo a data de hoje, nas unidades de atribuição direta informadas no DTO.
     */
    public function paginatePlanosEntregaVigentes(VigentesPEBuscaDTO $busca): LengthAwarePaginator
    {
        if ($busca->unidadesIds === []) {
            return new LengthAwarePaginatorConcrete([], 0, $busca->perPage, $busca->page);
        }

        return $this->baseVigentesQuery($busca->unidadesIds)
            ->with(['unidade:id,sigla,nome', 'programa:id,nome'])
            ->orderBy('numero')
            ->paginate(perPage: $busca->perPage, page: $busca->page);
    }

    /**
     * Query base dos PEs vigentes: status ATIVO, período corrente e sem arquivamento.
     *
     * @param string[] $unidadesIds
     * @return Builder<PlanoEntrega>
     */
    private function baseVigentesQuery(array $unidadesIds): Builder
    {
        $hoje = now();

        return $this->query()
            ->where('status', StatusEnum::ATIVO->value)
            ->whereIn('unidade_id', $unidadesIds)
            ->where('data_inicio', '<=', $hoje)
            ->where('data_fim', '>=', $hoje)
            ->whereNull('data_arquivamento');
    }

    /**
     * Query base dos PEs (distintos) com ao menos uma entrega/RE em atraso.
     * Fonte única de verdade para o contador do card e a listagem do hiperlink.
     */
    private function basePlanosEntregaComRegistroAtrasoQuery(RegistroExecucaoAtrasoPEBuscaDTO $busca)
    {
        return $this->query()
            ->whereIn('unidade_id', $busca->unidadesIds)
            ->where('status', StatusEnum::CONCLUIDO->value)
            ->where('data_fim', '<=', now()->subDays(self::DIAS_PENDENCIA_PROGRESSO))
            ->when($busca->criadosApos !== null, fn ($query) => $query->where('created_at', '>', $busca->criadosApos))
            ->whereHas('entregas', fn ($query) => $this->aplicarEntregaSemProgresso($query));
    }

    /**
     * Query de entregas (planos_entregas_entregas) sem progresso cujo PE está atrasado.
     *
     * @param string[] $unidadesIds
     * @return \Illuminate\Database\Eloquent\Builder<PlanoEntregaEntrega>
     */
    private function entregasSemProgressoAtrasadasQuery(array $unidadesIds, ?string $planoEntregaCriadoApos)
    {
        return PlanoEntregaEntrega::query()
            ->whereHas('planoEntrega', function ($query) use ($unidadesIds, $planoEntregaCriadoApos) {
                $query
                    ->whereIn('unidade_id', $unidadesIds)
                    ->where('status', StatusEnum::CONCLUIDO->value)
                    ->where('data_fim', '<=', now()->subDays(self::DIAS_PENDENCIA_PROGRESSO));

                if ($planoEntregaCriadoApos !== null) {
                    $query->where('created_at', '>', $planoEntregaCriadoApos);
                }
            })
            ->tap(fn ($query) => $this->aplicarEntregaSemProgresso($query));
    }

    /**
     * Aplica o filtro "entrega sem nenhum registro de progresso".
     *
     * A subquery é bruta (não passa pelo model), então o global scope de SoftDeletes
     * não é aplicado — filtra-se `deleted_at` explicitamente para que progressos
     * soft-deleted não sejam considerados progresso existente.
     */
    private function aplicarEntregaSemProgresso($query): void
    {
        $query->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from(self::PROGRESSOS_TABLE)
                ->whereColumn(self::PROGRESSO_FK_COLUMN, self::PLANO_ENTREGA_PK_COLUMN)
                ->whereNull(self::PROGRESSOS_TABLE . '.deleted_at');
        });
    }
}
