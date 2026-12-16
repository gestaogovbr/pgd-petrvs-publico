<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntrega\Eloquent;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Enums\Atribuicao;
use App\Enums\EntregaSituacao;
use App\Enums\StatusEnum;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\Eloquent\EnvioSemSucessoAntigoQuery;
use App\Repository\PlanoEntrega\Contracts\PlanoEntregaReadRepositoryContract;
use App\Support\DatabaseCapabilities;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaLegadoDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaAvaliacaoDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO;
use App\V2\PlanoEntrega\DTOs\AvaliacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\HomologacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\RegistroExecucaoAtrasoPEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\VigentesPEBuscaDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EsforcosEntregaDTO;
use App\V2\PlanoTrabalho\Esforco\EsforcoPlanoTrabalhoSqlSupport;
use Carbon\Carbon;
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
    use EnvioSemSucessoAntigoQuery;

    private const DIAS_PENDENCIA_PROGRESSO = 31;
    private const PLANO_ENTREGA_ID_COLUMN = 'planos_entregas_entregas.plano_entrega_id';
    private const PLANO_ENTREGA_PK_COLUMN = 'planos_entregas_entregas.id';
    private const PROGRESSOS_TABLE = 'planos_entregas_entregas_progressos';
    private const PROGRESSO_FK_COLUMN = 'planos_entregas_entregas_progressos.plano_entrega_entrega_id';
    private const REGISTROS_EXECUCAO_TABLE = 'planos_entregas_entregas_registros_execucao';
    private const REGISTROS_EXECUCAO_FK_COLUMN = 'planos_entregas_entregas_registros_execucao.plano_entrega_entrega_id';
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

    public function listarEmExecucaoDaUnidade(string $unidadeId): array
    {
        return $this->query()
            ->where('unidade_id', $unidadeId)
            ->where('status', StatusEnum::ATIVO->value)
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (PlanoEntrega $p): array => ['id' => (string) $p->id, 'nome' => (string) $p->nome])
            ->all();
    }

    public function findByIdComRelacoes(string $id): ?PlanoEntrega
    {
        /** @var PlanoEntrega|null */
        return $this->model->newQuery()
            ->with(['unidade:id,nome,sigla', 'programa:id,nome'])
            ->find($id);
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

    public function chunkEnviosSemSucessoHaMaisDe(Carbon $antesDe, int $size, callable $callback): void
    {
        $query = PlanoEntrega::query()
            ->whereNull('deleted_at')
            ->whereIn('status', StatusEnum::permitemEnvioPlanoEntrega());

        $this->aplicarFiltroEnvioSemSucessoHaMaisDe($query, $antesDe);

        $query->chunkById($size, $callback);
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
            ->withCount('entregas')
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
            ->withCount('entregas')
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

    /**
     * Todas as Entregas de um plano com os campos necessários à checagem de
     * integridade do cadastro (envio para homologação). Carrega o registro
     * completo, já que a validação cobre meta, datas, demandante e repetição.
     */
    public function findAllEntregasCompletasByPlanoId(string $planoEntregaId): Collection
    {
        return PlanoEntregaEntrega::where('plano_entrega_id', $planoEntregaId)
            ->orderBy('numero')
            ->get();
    }

    public function existeEntregaNaoFinalizada(string $planoEntregaId): bool
    {
        return PlanoEntregaEntrega::where('plano_entrega_id', $planoEntregaId)
            ->where('situacao', '!=', EntregaSituacao::FINALIZADA->value)
            ->exists();
    }

    /**
     * #2461 RN43: resumo das entregas de um plano para a tabela da Tela Específica
     * (datas, meta, vínculos, ponto focal, situação e esforço por entrega). Ordenado
     * por nome (`pee.descricao`) e, como desempate, pela data de início.
     *
     * @return array<int, array<string, mixed>>
     */
    public function resumoEntregasPorPlano(string $planoEntregaId): array
    {
        $esforcos = $this->esforcosPorPlano($planoEntregaId);

        $rows = DB::table('planos_entregas_entregas as pee')
            ->leftJoin('usuarios as pf', 'pf.id', '=', 'pee.ponto_focal_id')
            ->leftJoin('entregas as cat', 'cat.id', '=', 'pee.entrega_id')
            ->where('pee.plano_entrega_id', $planoEntregaId)
            ->whereNull('pee.deleted_at')
            // Ordem padrão por nome; a collation unicode_ci ignora caixa e acentos.
            ->orderBy('pee.descricao')
            ->orderBy('pee.data_inicio')
            ->selectRaw('pee.id, pee.descricao_entrega, pee.descricao, pee.data_inicio, pee.data_fim,
                pee.meta, pee.realizado, cat.tipo_indicador, pee.etiquetas, pee.situacao,
                COALESCE(pf.nome_social, pf.nome) as ponto_focal_nome')
            ->selectRaw('EXISTS(SELECT 1 FROM planos_entregas_entregas_objetivos peo
                WHERE peo.entrega_id = pee.id AND peo.deleted_at IS NULL) as vinculo_planejamento')
            ->selectRaw('EXISTS(SELECT 1 FROM planos_entregas_entregas_processos pep
                WHERE pep.entrega_id = pee.id AND pep.deleted_at IS NULL) as vinculo_cadeia_valor')
            ->selectRaw('EXISTS(SELECT 1 FROM planos_entregas_entregas_vinculos sup
                WHERE sup.deleted_at IS NULL
                  AND ((sup.entrega_id = pee.id AND sup.direcao = \'SUPERIOR\')
                    OR (sup.entrega_vinculada_id = pee.id AND sup.direcao = \'SUBORDINADA\'))) as vinculo_entrega_superior')
            ->selectRaw('EXISTS(SELECT 1 FROM planos_entregas_entregas_vinculos filhas
                WHERE filhas.deleted_at IS NULL
                  AND ((filhas.entrega_vinculada_id = pee.id AND filhas.direcao = \'SUPERIOR\')
                    OR (filhas.entrega_id = pee.id AND filhas.direcao = \'SUBORDINADA\'))) as vinculo_entrega_subordinada')
            ->get();

        return $rows->map(fn ($r) => $this->completaLinhaComEsforcos((array) $r, $esforcos))->all();
    }

    /**
     * #2461 RN43: esforço planejado/realizado por Entrega do plano, na mesma fórmula
     * canônica de `resumoEscalarEntrega` ({@see EsforcoPlanoTrabalhoSqlSupport}).
     * Entregas sem PT vinculado não aparecem no mapa (contam 0 no consumidor).
     *
     * @return array<string, EsforcosEntregaDTO> [entrega_id => esforcos]
     */
    public function esforcosPorPlano(string $planoEntregaId): array
    {
        return $this->esforcosAgrupados([$planoEntregaId], 'pte.plano_entrega_entrega_id');
    }

    /**
     * #2461 RN38/RN39: esforço planejado/realizado por Plano de Entrega, em lote,
     * na MESMA fórmula canônica de `esforcosPorPlano` ({@see EsforcoPlanoTrabalhoSqlSupport},
     * com dias úteis e períodos avaliativos CONCLUIDO/AVALIADO). Planos sem PT
     * vinculado não aparecem no mapa (contam 0 no consumidor).
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, EsforcosEntregaDTO> [plano_entrega_id => esforcos]
     */
    public function esforcosPorPlanosEntrega(array $planosEntregaIds): array
    {
        if ($planosEntregaIds === []) {
            return [];
        }

        return $this->esforcosAgrupados($planosEntregaIds, 'pee.plano_entrega_id');
    }

    /**
     * Consulta base do esforço (fórmula canônica), parametrizável pelo agrupamento:
     * por Entrega (`pte.plano_entrega_entrega_id`, tela específica) ou por PE
     * (`pee.plano_entrega_id`, listagem v2). Fonte única das duas telas.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, EsforcosEntregaDTO> [chave_agrupamento => esforcos]
     */
    private function esforcosAgrupados(array $planosEntregaIds, string $groupByColumn): array
    {
        $esforcoPlanejadoHoras = EsforcoPlanoTrabalhoSqlSupport::esforcoPlanejadoHorasSql();
        $esforcoExecutadoHoras = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoHorasSql();
        $esforcoExecutadoJoin = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoPteJoinSql(
            EsforcoPlanoTrabalhoSqlSupport::escopoPtePorPlanosEntregaSql(count($planosEntregaIds)),
        );

        $placeholders = implode(', ', array_fill(0, count($planosEntregaIds), '?'));

        $rows = DB::select(
            <<<SQL
            SELECT
                {$groupByColumn} AS chave,
                COALESCE(SUM({$esforcoPlanejadoHoras}), 0) AS planejado,
                COALESCE(SUM({$esforcoExecutadoHoras}), 0) AS realizado
            FROM planos_trabalhos_entregas pte
            INNER JOIN planos_trabalhos pt ON pt.id = pte.plano_trabalho_id AND pt.deleted_at IS NULL
            INNER JOIN planos_entregas_entregas pee
                ON pee.id = pte.plano_entrega_entrega_id AND pee.deleted_at IS NULL
            {$esforcoExecutadoJoin}
            WHERE pee.plano_entrega_id IN ({$placeholders})
              AND pte.deleted_at IS NULL
            GROUP BY {$groupByColumn}
            SQL,
            // Ordem posicional: escopo do JOIN de esforço executado, depois o WHERE.
            [...$planosEntregaIds, ...$planosEntregaIds],
        );

        $mapa = [];
        foreach ($rows as $row) {
            $mapa[$row->chave] = new EsforcosEntregaDTO(
                planejado: (float) $row->planejado,
                realizado: (float) $row->realizado,
            );
        }

        return $mapa;
    }

    /**
     * Preenche o esforço da linha; entrega sem PT vinculado conta 0.
     *
     * @param array<string, mixed> $linha
     * @param array<string, EsforcosEntregaDTO> $esforcos
     * @return array<string, mixed>
     */
    private function completaLinhaComEsforcos(array $linha, array $esforcos): array
    {
        $esforcosEntrega = $esforcos[$linha['id']] ?? null;
        $linha['esforco_planejado'] = $esforcosEntrega?->planejado ?? 0.0;
        $linha['esforco_realizado'] = $esforcosEntrega?->realizado ?? 0.0;

        return $linha;
    }

    /**
     * Soma o esforço planejado/realizado de um mapa por entrega.
     *
     * @param array<string, EsforcosEntregaDTO> $esforcos
     */
    private function somaEsforcos(array $esforcos): EsforcosEntregaDTO
    {
        $planejado = 0.0;
        $realizado = 0.0;

        foreach ($esforcos as $esforco) {
            $planejado += $esforco->planejado;
            $realizado += $esforco->realizado;
        }

        return new EsforcosEntregaDTO(planejado: $planejado, realizado: $realizado);
    }

    /**
     * #2461 RN43: participantes (com contribuição) por entrega de um plano, agregados
     * numa única consulta. Retorna mapa entregaId => lista de {nome}.
     *
     * @return array<string, array<int, array{nome: string}>>
     */
    public function participantesPorPlano(string $planoEntregaId): array
    {
        $rows = DB::table('planos_trabalhos_entregas as pte')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->join('usuarios as u', 'u.id', '=', 'pt.usuario_id')
            ->join('planos_entregas_entregas as pee', 'pee.id', '=', 'pte.plano_entrega_entrega_id')
            ->where('pee.plano_entrega_id', $planoEntregaId)
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->whereNull('pee.deleted_at')
            ->orderByRaw('COALESCE(u.nome_social, u.nome)')
            ->select('pte.plano_entrega_entrega_id as entrega_id', DB::raw('COALESCE(u.nome_social, u.nome) as nome'))
            ->distinct()
            ->get();

        $mapa = [];
        foreach ($rows as $r) {
            $mapa[$r->entrega_id][] = ['nome' => $r->nome];
        }

        return $mapa;
    }

    public function findEntregaById(string $entregaId): ?PlanoEntregaEntrega
    {
        return PlanoEntregaEntrega::find($entregaId);
    }

    public function existeSobreposicaoPeriodoNaUnidade(string $unidadeId, string $dataInicio, string $dataFim, ?string $excluirPlanoEntregaId = null): bool
    {
        return $this->query()
            ->where('unidade_id', $unidadeId)
            ->where('status', '!=', StatusEnum::CANCELADO->value)
            ->whereNull('data_arquivamento')
            ->where('data_inicio', '<=', $dataFim)
            ->where('data_fim', '>=', $dataInicio)
            ->when($excluirPlanoEntregaId !== null, fn ($q) => $q->where('id', '!=', $excluirPlanoEntregaId))
            ->exists();
    }

    /**
     * RN22: verifica se existe alguma entrega do plano cujo período (data_inicio/data_fim)
     * caia fora da nova vigência informada. Entregas sem datas definidas são ignoradas.
     */
    public function existeEntregaForaDoPeriodo(string $planoEntregaId, string $dataInicio, string $dataFim): bool
    {
        return DB::table('planos_entregas_entregas')
            ->where('plano_entrega_id', $planoEntregaId)
            ->whereNull('deleted_at')
            ->where(function ($query) use ($dataInicio, $dataFim) {
                $query->where(function ($q) use ($dataInicio) {
                    $q->whereNotNull('data_inicio')->where('data_inicio', '<', $dataInicio);
                })->orWhere(function ($q) use ($dataFim) {
                    $q->whereNotNull('data_fim')->where('data_fim', '>', $dataFim);
                });
            })
            ->exists();
    }

    public function buscarIndicadores(string $planoEntregaId): PlanoEntregaIndicadoresDTO
    {
        $entregas = DB::table('planos_entregas_entregas')
            ->where('plano_entrega_id', $planoEntregaId)
            ->whereNull('deleted_at')
            ->selectRaw('COUNT(*) as total')
            ->first();

        $participantes = DB::table('planos_entregas_entregas as pee')
            ->join('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->where('pee.plano_entrega_id', $planoEntregaId)
            ->whereNull('pee.deleted_at')
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->distinct()
            ->count('pt.usuario_id');

        // #2461 RN38/RN39: esforço do plano = soma dos esforços por entrega (mesma
        // fórmula da Tela de Entrega). RN35-V: PTs distintos vinculados.
        $totais = $this->somaEsforcos($this->esforcosPorPlano($planoEntregaId));
        $planosTrabalho = DB::table('planos_entregas_entregas as pee')
            ->join('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->where('pee.plano_entrega_id', $planoEntregaId)
            ->whereNull('pee.deleted_at')
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->selectRaw('COUNT(DISTINCT pt.id) as planos_trabalho')
            ->first();

        $vinculadasPlanejamento = DB::table('planos_entregas_entregas as pee')
            ->join('planos_entregas_entregas_objetivos as peeo', 'peeo.entrega_id', '=', 'pee.id')
            ->where('pee.plano_entrega_id', $planoEntregaId)
            ->whereNull('pee.deleted_at')
            ->whereNull('peeo.deleted_at')
            ->distinct()
            ->count('pee.id');

         $vinculadasCadeiaValor = DB::table('planos_entregas_entregas as pee')
             ->join('planos_entregas_entregas_processos as peep', 'peep.entrega_id', '=', 'pee.id')
             ->where('pee.plano_entrega_id', $planoEntregaId)
             ->whereNull('pee.deleted_at')
             ->whereNull('peep.deleted_at')
             ->distinct()
             ->count('pee.id');

         // "Outras entregas": vínculo com outra Entrega — é a vinculada de uma entrega
         // superior (row como filha) ou vinculou alguma Entrega subordinada (row como
         // vinculada) na tabela planos_entregas_entregas_vinculos. Não é mutuamente
         // exclusivo com Planejamento Institucional/Cadeia de Valor.
         $vinculadasOutras = DB::table('planos_entregas_entregas as pee')
             ->where('pee.plano_entrega_id', $planoEntregaId)
             ->whereNull('pee.deleted_at')
             ->where(function ($query) {
                 $query->whereExists(function ($sub) {
                         $sub->selectRaw('1')
                             ->from('planos_entregas_entregas_vinculos as sup')
                             ->whereColumn('sup.entrega_id', 'pee.id')
                             ->whereNull('sup.deleted_at');
                     })
                     ->orWhereExists(function ($sub) {
                         $sub->selectRaw('1')
                             ->from('planos_entregas_entregas_vinculos as filhas')
                             ->whereColumn('filhas.entrega_vinculada_id', 'pee.id')
                             ->whereNull('filhas.deleted_at');
                     });
             })
             ->distinct()
             ->count('pee.id');

         // "Sem vinculação": sem objetivo, sem processo, sem vínculo com outra Entrega
         // (nem como filha, nem como vinculada).
         $semVinculacao = DB::table('planos_entregas_entregas as pee')
             ->leftJoin('planos_entregas_entregas_objetivos as peeo', function ($join) {
                 $join->on('peeo.entrega_id', '=', 'pee.id')->whereNull('peeo.deleted_at');
             })
             ->leftJoin('planos_entregas_entregas_processos as peep', function ($join) {
                 $join->on('peep.entrega_id', '=', 'pee.id')->whereNull('peep.deleted_at');
             })
             ->where('pee.plano_entrega_id', $planoEntregaId)
             ->whereNull('pee.deleted_at')
             ->whereNull('peeo.id')
             ->whereNull('peep.id')
             ->whereNotExists(function ($sub) {
                 $sub->selectRaw('1')
                     ->from('planos_entregas_entregas_vinculos as vinc')
                     ->where(function ($q) {
                         $q->whereColumn('vinc.entrega_id', 'pee.id')
                             ->orWhereColumn('vinc.entrega_vinculada_id', 'pee.id');
                     })
                     ->whereNull('vinc.deleted_at');
             })
             ->distinct()
             ->count('pee.id');

        return new PlanoEntregaIndicadoresDTO(
            quantidadeEntregas: (int) ($entregas->total ?? 0),
            esforcoPlanejado: round($totais->planejado, 1),
            esforcoRealizado: round($totais->realizado, 1),
            quantidadePlanosTrabalhoVinculados: (int) ($planosTrabalho->planos_trabalho ?? 0),
            quantidadeParticipantes: $participantes,
            entregasVinculadasPlanejamento: $vinculadasPlanejamento,
            entregasVinculadasCadeiaValor: $vinculadasCadeiaValor,
            entregasVinculadasOutras: $vinculadasOutras,
            entregasSemVinculacao: $semVinculacao,
        );
    }

    /**
     * #2461 RN64/RN65: última avaliação do Plano de Entregas (nota, descrição,
     * justificativa, data e avaliador). Retorna null quando ainda não avaliado.
     */
    public function buscarAvaliacao(string $planoEntregaId): ?PlanoEntregaAvaliacaoDTO
    {
        $row = DB::table('avaliacoes as a')
            ->leftJoin('tipos_avaliacoes_notas as tan', 'tan.id', '=', 'a.tipo_avaliacao_nota_id')
            ->leftJoin('usuarios as u', 'u.id', '=', 'a.avaliador_id')
            ->where('a.plano_entrega_id', $planoEntregaId)
            ->whereNull('a.deleted_at')
            ->whereNull('a.cancelada_em')
            ->orderByDesc('a.data_avaliacao')
            ->select('a.nota', 'a.justificativa', 'a.data_avaliacao', 'tan.descricao as nota_descricao', 'u.nome as avaliador')
            ->first();

        if ($row === null) {
            return null;
        }

        return new PlanoEntregaAvaliacaoDTO(
            nota: $this->extrairNota($row->nota),
            notaDescricao: $row->nota_descricao,
            justificativa: $row->justificativa,
            dataAvaliacao: $row->data_avaliacao,
            avaliador: $row->avaliador,
        );
    }

    public function buscarDadosLegado(string $planoEntregaId): PlanoEntregaLegadoDTO
    {
        $row = DB::table('planos_entregas as pe')
            ->leftJoin('planejamentos as pl', function ($join): void {
                $join->on('pl.id', '=', 'pe.planejamento_id')->whereNull('pl.deleted_at');
            })
            ->leftJoin('cadeias_valores as cv', function ($join): void {
                $join->on('cv.id', '=', 'pe.cadeia_valor_id')->whereNull('cv.deleted_at');
            })
            ->leftJoin('planos_entregas as sup', function ($join): void {
                $join->on('sup.id', '=', 'pe.plano_entrega_id')->whereNull('sup.deleted_at');
            })
            ->leftJoin('usuarios as u', 'u.id', '=', 'pe.criacao_usuario_id')
            ->where('pe.id', $planoEntregaId)
            ->whereNull('pe.deleted_at')
            ->select(
                'pl.nome as planejamento_nome',
                'cv.nome as cadeia_valor_nome',
                'sup.numero as plano_superior_numero',
                'sup.nome as plano_superior_nome',
                DB::raw('COALESCE(u.nome_social, u.nome) as criador_nome'),
            )
            ->first();

        return new PlanoEntregaLegadoDTO(
            planejamentoNome: $row?->planejamento_nome,
            cadeiaValorNome: $row?->cadeia_valor_nome,
            planoSuperiorNumero: isset($row->plano_superior_numero) ? (int) $row->plano_superior_numero : null,
            planoSuperiorNome: $row?->plano_superior_nome,
            criadorNome: $row?->criador_nome,
        );
    }

    /** A coluna nota é JSON (ex.: "\"Alto desempenho\""); normaliza para string simples. */
    private function extrairNota(?string $notaJson): ?string
    {
        if ($notaJson === null) {
            return null;
        }
        $decoded = json_decode($notaJson, true);

        return is_string($decoded) ? $decoded : (string) $notaJson;
    }

    /**
     * #2461 RN64: notas possíveis para avaliar o PE — escala do tipo de avaliação
     * do regramento (programa.tipo_avaliacao_plano_entrega_id), ordenadas por sequência.
     *
     * @return array<int, array{id: string, nota: ?string, descricao: ?string, cor: ?string, icone: ?string, justifica: bool, aprova: bool}>
     */
    public function buscarNotasAvaliacao(string $planoEntregaId): array
    {
        $rows = DB::table('tipos_avaliacoes_notas as tan')
            ->join('programas as prog', 'prog.tipo_avaliacao_plano_entrega_id', '=', 'tan.tipo_avaliacao_id')
            ->join('planos_entregas as pe', 'pe.programa_id', '=', 'prog.id')
            ->where('pe.id', $planoEntregaId)
            ->whereNull('tan.deleted_at')
            ->whereNull('prog.deleted_at')
            ->whereNull('pe.deleted_at')
            ->orderBy('tan.sequencia')
            ->select('tan.id', 'tan.nota', 'tan.descricao', 'tan.cor', 'tan.icone', 'tan.justifica', 'tan.aprova')
            ->get();

        return $rows->map(fn ($r) => [
            'id' => $r->id,
            'nota' => $this->extrairNota($r->nota),
            'descricao' => $r->descricao,
            'cor' => $r->cor,
            'icone' => $r->icone,
            'justifica' => (bool) $r->justifica,
            'aprova' => (bool) $r->aprova,
        ])->all();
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

    /**
     * #2288 RN27-RN29: conta participantes distintos por PE, separados entre os da
     * própria Unidade Executora e os de outras unidades.
     *
     * RN28: cada participante é contado UMA única vez em cada grupo, mesmo com
     * vários PTs ou várias Entregas — garantido pelo EXISTS + DISTINCT.
     *
     * RN29: a lotação prevalece sobre a vinculação. O participante é considerado da
     * própria unidade quando possui atribuição LOTADO na unidade executora do PE;
     * caso contrário (inclusive quando contribui por PT de outra unidade) entra em
     * outras unidades. As duas contagens são mutuamente exclusivas, logo um
     * participante lotado na unidade do PE nunca é contado também em outras.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, array{da_unidade: int, de_outras_unidades: int}>
     */
    public function participantesPorPlanosEntrega(array $planosEntregaIds): array
    {
        if (empty($planosEntregaIds)) {
            return [];
        }

        $lotadoNaUnidade = 'EXISTS(SELECT 1 FROM unidades_integrantes ui
            INNER JOIN unidades_integrantes_atribuicoes uia
                ON uia.unidade_integrante_id = ui.id
                AND uia.atribuicao = ?
                AND uia.deleted_at IS NULL
            WHERE ui.usuario_id = pt.usuario_id
                AND ui.unidade_id = pe.unidade_id
                AND ui.deleted_at IS NULL)';

        $results = DB::table('planos_entregas_entregas as pee')
            ->join('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->whereIn('pee.plano_entrega_id', $planosEntregaIds)
            ->whereNull('pee.deleted_at')
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->groupBy('pee.plano_entrega_id')
            ->select(
                'pee.plano_entrega_id',
                DB::raw("COUNT(DISTINCT CASE WHEN {$lotadoNaUnidade} THEN pt.usuario_id END) as da_unidade"),
                DB::raw("COUNT(DISTINCT CASE WHEN NOT {$lotadoNaUnidade} THEN pt.usuario_id END) as de_outras_unidades")
            )
            ->addBinding([Atribuicao::LOTADO->value, Atribuicao::LOTADO->value], 'select')
            ->get();

        $map = [];
        foreach ($results as $row) {
            $map[$row->plano_entrega_id] = [
                'da_unidade' => (int) $row->da_unidade,
                'de_outras_unidades' => (int) $row->de_outras_unidades,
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
            ->withCount('entregas')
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
            ->withCount('entregas')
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
     * A entrega só é "sem progresso" sem registro na tabela nova nem na de progressos legados.
     *
     * A subquery é bruta (não passa pelo model), então o global scope de SoftDeletes
     * não é aplicado — filtra-se `deleted_at` explicitamente para que registros
     * soft-deleted não sejam considerados progresso existente.
     */
    private function aplicarEntregaSemProgresso($query): void
    {
        $query->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from(self::PROGRESSOS_TABLE)
                ->whereColumn(self::PROGRESSO_FK_COLUMN, self::PLANO_ENTREGA_PK_COLUMN)
                ->whereNull(self::PROGRESSOS_TABLE . '.deleted_at');
        })->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from(self::REGISTROS_EXECUCAO_TABLE)
                ->whereColumn(self::REGISTROS_EXECUCAO_FK_COLUMN, self::PLANO_ENTREGA_PK_COLUMN)
                ->whereNull(self::REGISTROS_EXECUCAO_TABLE . '.deleted_at');
        });
    }
}
