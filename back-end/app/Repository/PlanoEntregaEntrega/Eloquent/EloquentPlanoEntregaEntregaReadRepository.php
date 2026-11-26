<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Eloquent;

use App\Enums\ComentarioPrivacidadeEnum;
use App\Enums\EntregaSituacao;
use App\Enums\PlanoEntregaStatus;
use App\Enums\StatusEnum;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaLegadoDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO;
use App\V2\PlanoTrabalho\Esforco\EsforcoPlanoTrabalhoSqlSupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaEntrega>
 */
class EloquentPlanoEntregaEntregaReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaEntregaReadRepositoryContract
{
    /** Chave do JSON meta/realizado (formato EntregaValor da v1) para os tipos que a v2 não trata. */
    private const CHAVE_META_POR_TIPO_LEGADO = [
        'VALOR' => 'valor',
        'QUALITATIVO' => 'qualitativo',
    ];

    public function __construct(PlanoEntregaEntrega $model)
    {
        $this->model = $model;
    }

    public function findByIdAndPlano(string $id, string $planoEntregaId): ?Model
    {
        return $this->findOneBy([
            'id' => $id,
            'plano_entrega_id' => $planoEntregaId,
        ]);
    }

    /**
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    /**
     * #2431 RN90-95: histórico de transições de situação da entrega (status_justificativas),
     * com responsável e justificativa, em ordem cronológica.
     *
     * @return array<int, array{codigo: string, justificativa: ?string, data_hora: ?string, responsavel: ?string}>
     */
    public function historicoEntrega(string $entregaId): array
    {
        $rows = DB::table('status_justificativas as sj')
            ->leftJoin('usuarios as u', 'u.id', '=', 'sj.usuario_id')
            ->where('sj.plano_entrega_entrega_id', $entregaId)
            ->whereNull('sj.deleted_at')
            ->orderBy('sj.created_at')
            ->select('sj.codigo', 'sj.justificativa', 'sj.created_at as data_hora', DB::raw('COALESCE(u.nome_social, u.nome) as responsavel'))
            ->get();

        return $rows->map(fn ($r) => [
            'codigo' => $r->codigo,
            'justificativa' => $r->justificativa,
            'data_hora' => $r->data_hora,
            'responsavel' => $r->responsavel,
        ])->all();
    }

    /**
     * Dados da v1 que a tela v2 da Entrega não trata: catálogo e tipo de indicador originais
     * (incluindo VALOR e QUALITATIVO), parcelas de progresso, homologação, entrega superior
     * (entrega_pai_id), produtos e comentários públicos.
     */
    public function buscarDadosLegado(string $entregaId): EntregaLegadoDTO
    {
        $row = DB::table('planos_entregas_entregas as pee')
            ->leftJoin('entregas as e', function ($join): void {
                $join->on('e.id', '=', 'pee.entrega_id')->whereNull('e.deleted_at');
            })
            ->leftJoin('planos_entregas_entregas as pai', function ($join): void {
                $join->on('pai.id', '=', 'pee.entrega_pai_id')->whereNull('pai.deleted_at');
            })
            ->leftJoin('unidades as un', 'un.id', '=', 'pai.unidade_id')
            ->leftJoin('planos_entregas as pep', function ($join): void {
                $join->on('pep.id', '=', 'pai.plano_entrega_id')->whereNull('pep.deleted_at');
            })
            ->where('pee.id', $entregaId)
            ->whereNull('pee.deleted_at')
            ->select(
                'e.nome as catalogo_nome',
                'e.tipo_indicador',
                'pee.meta',
                'pee.progresso_inicio',
                'pee.realizado',
                'pee.progresso_esperado',
                'pee.progresso_realizado',
                'pee.homologado',
                'pai.descricao as pai_nome',
                'un.sigla as pai_unidade_sigla',
                'pep.numero as pai_plano_numero',
                'pep.nome as pai_plano_nome',
            )
            ->first();

        $tipo = $row?->tipo_indicador;

        return new EntregaLegadoDTO(
            formatoMetaLegado: array_key_exists((string) $tipo, self::CHAVE_META_POR_TIPO_LEGADO),
            catalogoNome: $row?->catalogo_nome,
            tipoIndicador: $tipo,
            metaOriginal: $this->valorOriginal($row?->meta, $tipo),
            progressoInicioOriginal: $this->valorOriginal($row?->progresso_inicio, $tipo),
            realizadoOriginal: $this->valorOriginal($row?->realizado, $tipo),
            progressoEsperado: isset($row->progresso_esperado) ? (float) $row->progresso_esperado : null,
            progressoRealizado: isset($row->progresso_realizado) ? (float) $row->progresso_realizado : null,
            homologado: (bool) ($row->homologado ?? false),
            entregaSuperiorNome: $row?->pai_nome,
            entregaSuperiorUnidadeSigla: $row?->pai_unidade_sigla,
            entregaSuperiorPlanoNumero: isset($row->pai_plano_numero) ? (int) $row->pai_plano_numero : null,
            entregaSuperiorPlanoNome: $row?->pai_plano_nome,
            produtos: $this->produtosDaEntrega($entregaId),
            comentarios: $this->comentariosPublicosDaEntrega($entregaId),
        );
    }

    /**
     * Valor no formato original da v1 para os tipos que a v2 não trata (VALOR e QUALITATIVO).
     * Para os demais tipos retorna null: a v2 já exibe o valor.
     */
    private function valorOriginal(?string $json, ?string $tipoIndicador): ?string
    {
        $chave = self::CHAVE_META_POR_TIPO_LEGADO[$tipoIndicador] ?? null;

        if ($chave === null || $json === null) {
            return null;
        }

        $decoded = json_decode($json, true);
        $valor = is_array($decoded) ? ($decoded[$chave] ?? null) : null;

        return $valor === null ? null : (string) $valor;
    }

    /** @return list<array{nome: string, tipo: ?string}> */
    private function produtosDaEntrega(string $entregaId): array
    {
        return DB::table('planos_entregas_entregas_produtos as pp')
            ->join('produtos as p', 'p.id', '=', 'pp.produto_id')
            ->where('pp.entrega_id', $entregaId)
            ->whereNull('pp.deleted_at')
            ->whereNull('p.deleted_at')
            ->orderBy('p.nome')
            ->get(['p.nome', 'p.tipo'])
            ->map(static fn ($r): array => ['nome' => (string) $r->nome, 'tipo' => $r->tipo])
            ->all();
    }

    /** @return list<array{texto: string, data_comentario: ?string, autor: ?string}> */
    private function comentariosPublicosDaEntrega(string $entregaId): array
    {
        return DB::table('comentarios as c')
            ->leftJoin('usuarios as u', 'u.id', '=', 'c.usuario_id')
            ->where('c.plano_entrega_entrega_id', $entregaId)
            ->where('c.privacidade', ComentarioPrivacidadeEnum::PUBLICO->value)
            ->whereNull('c.deleted_at')
            ->orderBy('c.data_comentario')
            ->select('c.texto', 'c.data_comentario', DB::raw('COALESCE(u.nome_social, u.nome) as autor'))
            ->get()
            ->map(static fn ($r): array => [
                'texto' => (string) $r->texto,
                'data_comentario' => $r->data_comentario,
                'autor' => $r->autor,
            ])
            ->all();
    }

    public function findAllByPlanoComVinculos(string $planoEntregaId): \Illuminate\Database\Eloquent\Collection
    {
        return $this->query()
            ->where('plano_entrega_id', $planoEntregaId)
            ->with(['objetivos', 'processos'])
            ->orderBy('created_at')
            ->get();
    }

    public function findElegiveisInicioAutomatico(string $dataRef): \Illuminate\Database\Eloquent\Collection
    {
        return $this->query()
            ->where('iniciar_automaticamente', true)
            ->where('situacao', EntregaSituacao::INCLUIDA->value)
            ->whereDate('data_inicio', '<=', $dataRef)
            ->whereHas('planoEntrega', function ($query): void {
                $query->where('status', PlanoEntregaStatus::ATIVO->value);
            })
            ->get();
    }

    public function findByIdComRelacoes(string $id, string $planoEntregaId): ?Model
    {
        /** @var \App\Models\PlanoEntregaEntrega|null */
        return $this->query()
            ->where('id', $id)
            ->where('plano_entrega_id', $planoEntregaId)
            ->with(['unidade:id,sigla,nome', 'planoEntrega:id,numero,versao_tela', 'pontoFocal:id,nome,nome_social', 'entrega:id,tipo_indicador'])
            ->first();
    }

    public function findByIdAndPlanoComTipoIndicador(string $id, string $planoEntregaId): ?Model
    {
        /** @var \App\Models\PlanoEntregaEntrega|null */
        return $this->query()
            ->where('id', $id)
            ->where('plano_entrega_id', $planoEntregaId)
            ->with('entrega:id,tipo_indicador')
            ->first();
    }

    public function findByIdForUpdate(string $id): ?Model
    {
        /** @var \App\Models\PlanoEntregaEntrega|null */
        return $this->query()
            ->where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Resumo escalar da entrega em uma única consulta: esforço planejado/realizado
     * (soma ponderada dos PTs vinculados, fórmula canônica do PGD via
     * {@see EsforcoPlanoTrabalhoSqlSupport}) e flags de vínculo com planejamento e
     * cadeia de valor (via EXISTS correlacionado, respeitando soft-deletes).
     *
     *   planejado = Σ_pte ( CHD × dias úteis do PT × forca_trabalho / 100 )
     *   realizado = Σ_pte ( CHD × Σ_PA ( esforco_executado/100 × dias úteis do PA ) ),
     *               considerando apenas períodos avaliativos CONCLUIDO/AVALIADO registrados.
     */
    public function resumoEscalarEntrega(string $entregaId): ResumoEntregaDTO
    {
        $esforcoPlanejadoHoras = EsforcoPlanoTrabalhoSqlSupport::esforcoPlanejadoHorasSql();
        $esforcoExecutadoHoras = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoHorasSql();
        $esforcoExecutadoJoin = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoPteJoinSql();

        $row = DB::selectOne(
            <<<SQL
            SELECT
                COALESCE(SUM({$esforcoPlanejadoHoras}), 0) AS planejado,
                COALESCE(SUM({$esforcoExecutadoHoras}), 0) AS realizado,
                EXISTS(
                    SELECT 1 FROM planos_entregas_entregas_objetivos peo
                    WHERE peo.entrega_id = ? AND peo.deleted_at IS NULL
                ) AS vinculo_planejamento,
                EXISTS(
                    SELECT 1 FROM planos_entregas_entregas_processos pep
                    WHERE pep.entrega_id = ? AND pep.deleted_at IS NULL
                ) AS vinculo_cadeia_valor
            FROM planos_trabalhos_entregas pte
            INNER JOIN planos_trabalhos pt ON pt.id = pte.plano_trabalho_id AND pt.deleted_at IS NULL
            {$esforcoExecutadoJoin}
            WHERE pte.plano_entrega_entrega_id = ?
              AND pte.deleted_at IS NULL
            SQL,
            [$entregaId, $entregaId, $entregaId],
        );

        return new ResumoEntregaDTO(
            esforcoPlanejado: (float) ($row->planejado ?? 0),
            esforcoRealizado: (float) ($row->realizado ?? 0),
            vinculoPlanejamento: (bool) ($row->vinculo_planejamento ?? false),
            vinculoCadeiaValor: (bool) ($row->vinculo_cadeia_valor ?? false),
        );
    }

    /**
     * Participantes com contribuição vinculada à entrega (avatares do resumo executivo).
     * RN28/RN30: um participante por usuário, apontando para o último Plano de
     * Trabalho NÃO cancelado pactuado com a entrega — o avatar de participante cujo
     * PT foi cancelado deixa de ser contabilizado (a tela da entrega não deve
     * exibir avatar nem o ID de PT cancelado).
     *
     * @return array<int, array{usuario_id: string, nome: string, plano_trabalho_id: string}>
     */
    public function participantesDaEntrega(string $entregaId): array
    {
        $cancelado = StatusEnum::CANCELADO->value;

        $rows = DB::table('planos_trabalhos_entregas as pte')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->join('usuarios as u', 'u.id', '=', 'pt.usuario_id')
            ->where('pte.plano_entrega_entrega_id', $entregaId)
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->whereRaw('pt.id = (
                SELECT pt2.id FROM planos_trabalhos pt2
                JOIN planos_trabalhos_entregas pte2 ON pte2.plano_trabalho_id = pt2.id
                WHERE pt2.usuario_id = pt.usuario_id
                AND pte2.plano_entrega_entrega_id = ?
                AND pt2.deleted_at IS NULL
                AND pte2.deleted_at IS NULL
                AND pt2.status <> ?
                ORDER BY pt2.data_inicio DESC, pt2.created_at DESC
                LIMIT 1
            )', [$entregaId, $cancelado])
            ->orderBy('u.nome')
            ->select('u.id as usuario_id', DB::raw('COALESCE(u.nome_social, u.nome) as nome'), 'pt.id as plano_trabalho_id', 'pt.numero as plano_trabalho_numero')
            ->distinct()
            ->get();

        return $rows->map(fn ($r) => [
            'usuario_id' => $r->usuario_id,
            'nome' => $r->nome,
            'plano_trabalho_id' => $r->plano_trabalho_id,
            'plano_trabalho_numero' => (int) $r->plano_trabalho_numero,
        ])->all();
    }

    /**
     * Contribuições individuais (RN75): todos os Planos de Trabalho NÃO cancelados
     * pactuados que possuam contribuição vinculada à entrega — um registro (linha)
     * por PT. RN75-A: as linhas vêm ordenadas pela ordem alfabética do nome do
     * agente público (A→Z) e, dentro do mesmo nome, pela ordem cronológica da data
     * inicial de vigência do PT.
     *
     * Esforço planejado e realizado seguem a fórmula canônica do PGD (ponderada por
     * dias úteis e CHD), via {@see EsforcoPlanoTrabalhoSqlSupport}:
     *   planejado = CHD × dias úteis do PT × (forca_trabalho / 100)
     *   realizado = CHD × Σ_PA ( (esforco_executado / 100) × dias úteis do PA ),
     *               considerando apenas períodos avaliativos CONCLUIDO/AVALIADO registrados.
     *
     * @return array<int, array<string, mixed>>
     */
    public function contribuicoesIndividuais(string $entregaId): array
    {
        $chd = EsforcoPlanoTrabalhoSqlSupport::chdPtSql();
        $diasPeriodo = EsforcoPlanoTrabalhoSqlSupport::diasPeriodoPtSql();
        $esforcoExecutadoHoras = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoHorasSql();
        $esforcoExecutadoJoin = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoPteJoinSql();
        $cancelado = StatusEnum::CANCELADO->value;

        $rows = DB::select(
            <<<SQL
            SELECT
                COALESCE(u.nome_social, u.nome) AS participante,
                pt.id AS plano_trabalho_id,
                pt.numero AS plano_trabalho_numero,
                pt.status AS status,
                pt.data_inicio AS data_inicio,
                pt.data_fim AS data_fim,
                un.sigla AS unidade_sigla,
                ROUND(({$chd}) * {$diasPeriodo} * (pte.forca_trabalho / 100.0), 1) AS esforco_planejado,
                ROUND({$esforcoExecutadoHoras}, 1) AS esforco_realizado
            FROM (
                SELECT
                    pte_inner.id,
                    pte_inner.plano_trabalho_id,
                    pte_inner.forca_trabalho
                FROM planos_trabalhos_entregas pte_inner
                INNER JOIN planos_trabalhos pt_inner
                    ON pt_inner.id = pte_inner.plano_trabalho_id AND pt_inner.deleted_at IS NULL
                WHERE pte_inner.plano_entrega_entrega_id = ?
                  AND pte_inner.deleted_at IS NULL
                  AND pt_inner.status <> ?
                  AND pte_inner.id = (
                    SELECT pte2.id FROM planos_trabalhos_entregas pte2
                    WHERE pte2.plano_trabalho_id = pte_inner.plano_trabalho_id
                      AND pte2.plano_entrega_entrega_id = ?
                      AND pte2.deleted_at IS NULL
                    ORDER BY pte2.created_at DESC, pte2.id DESC
                    LIMIT 1
                  )
            ) pte
            INNER JOIN planos_trabalhos pt ON pt.id = pte.plano_trabalho_id
            INNER JOIN usuarios u ON u.id = pt.usuario_id
            INNER JOIN unidades un ON un.id = pt.unidade_id
            {$esforcoExecutadoJoin}
            ORDER BY u.nome ASC, pt.data_inicio ASC, pt.created_at ASC
            SQL,
            [$entregaId, $cancelado, $entregaId],
        );

        return array_map(static fn ($r) => [
            'participante' => $r->participante,
            'plano_trabalho_id' => $r->plano_trabalho_id,
            'plano_trabalho_numero' => (int) $r->plano_trabalho_numero,
            'status' => $r->status,
            'data_inicio' => $r->data_inicio,
            'data_fim' => $r->data_fim,
            'unidade_sigla' => $r->unidade_sigla,
            'esforco_planejado' => (float) $r->esforco_planejado,
            'esforco_realizado' => (float) $r->esforco_realizado,
        ], $rows);
    }

    /**
     * RN23-RN27: Planos de Trabalho com contribuição vinculada à entrega (mesmo
     * critério de contribuicoesIndividuais(): vínculo em planos_trabalhos_entregas
     * por plano_entrega_entrega_id, sem soft delete e sem PT cancelado), com status,
     * vigência e flag de período avaliativo enviado à avaliação.
     *
     * A flag vem da contagem de consolidações (sem soft delete) CONCLUIDO
     * (Aguardando Avaliação) ou AVALIADO relacionadas à contribuição da entrega
     * (linha em planos_trabalhos_consolidacoes_contribuicoes com
     * plano_entrega_entrega_id igual à entrega).
     *
     * @return list<\App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO>
     */
    public function ptsComContribuicaoParaValidacaoDatas(string $entregaId): array
    {
        $cancelado = StatusEnum::CANCELADO->value;
        $consolidacaoEnviada = StatusEnum::consolidacaoFinalizada();

        // Mesmo critério de contribuicoesIndividuais(): vínculo em
        // planos_trabalhos_entregas por plano_entrega_entrega_id, sem soft delete
        // (os models usam SoftDeletes) e sem PT cancelado.
        $pts = PlanoTrabalho::query()
            ->whereHas('entregas', fn ($q) => $q->where('plano_entrega_entrega_id', $entregaId))
            ->where('status', '!=', $cancelado)
            ->select('id', 'status', 'data_inicio', 'data_fim')
            ->withCount(['consolidacoes as possui_periodo_avaliativo_enviado' => fn ($q) => $q
                // RN23.II: período avaliativo relacionado à contribuição da entrega
                // (linha em planos_trabalhos_consolidacoes_contribuicoes com
                // plano_entrega_entrega_id igual à entrega), Aguardando Avaliação
                // (CONCLUIDO) ou Avaliado (AVALIADO).
                ->whereIn('status', $consolidacaoEnviada)
                ->whereHas('contribuicoes', fn ($c) => $c->where('plano_entrega_entrega_id', $entregaId)),
            ])
            ->get();

        return $pts->map(fn (PlanoTrabalho $pt) => PlanoTrabalhoValidacaoDatasDTO::fromPlanoTrabalho($pt))->all();
    }

    /**
     * #2676 RN04/RN13-17: Registros de Execução Individuais de uma entrega — as
     * contribuições de execução (planos_trabalhos_consolidacoes_contribuicoes) de
     * todos os PTs que possuem ou possuíram contribuição vinculada à entrega.
     *
     * Considera apenas contribuições efetivamente registradas (registrado_at != null)
     * e preserva o histórico (withTrashed na entrega do planejamento) — RN05.
     *
     * Lista apenas registros de PAs (consolidações) com status CONCLUIDO/AVALIADO —
     * a mesma lista contabilizada no esforço executado das demais telas de entrega
     * (paStatusExecucaoContabilizada()).
     *
     * Esforço realizado = CHD × dias úteis do PA × ptcc.esforco_executado / 100.
     * Esforço planejado = CHD × dias úteis do PA × pte.forca_trabalho / 100; null
     * quando a contribuição não tem entrega de planejamento de origem (executada sem
     * planejamento). CHD segue chdPtSql() (8 h quando carga_horaria = 0).
     *
     * @return array<int, array<string, mixed>>
     */
    public function registrosExecucaoIndividuais(string $entregaId, ?string $participanteId = null, ?string $periodoInicio = null, ?string $periodoFim = null): array
    {
        $query = DB::table('planos_trabalhos_consolidacoes_contribuicoes as ptcc')
            ->join('planos_trabalhos_consolidacoes as cons', 'cons.id', '=', 'ptcc.plano_trabalho_consolidacao_id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'cons.plano_trabalho_id')
            ->join('usuarios as u', 'u.id', '=', 'pt.usuario_id')
            ->leftJoin('planos_trabalhos_entregas as pte', 'pte.id', '=', 'ptcc.plano_trabalho_entrega_id')
            ->where('ptcc.plano_entrega_entrega_id', $entregaId)
            ->whereNull('ptcc.deleted_at')
            ->whereNotNull('ptcc.registrado_at')
            ->whereNull('cons.deleted_at')
            ->whereNull('pt.deleted_at')
            ->whereIn('cons.status', EsforcoPlanoTrabalhoSqlSupport::paStatusExecucaoContabilizada());

        if ($participanteId !== null) {
            $query->where('pt.usuario_id', $participanteId);
        }

        if ($periodoInicio !== null) {
            $query->whereDate('pt.data_fim', '>=', $periodoInicio);
        }

        if ($periodoFim !== null) {
            $query->whereDate('pt.data_inicio', '<=', $periodoFim);
        }

        $rows = $query
            ->orderByDesc('ptcc.registrado_at')
            ->select(
                'ptcc.id',
                'ptcc.descricao',
                'ptcc.esforco_executado',
                'ptcc.registrado_at',
                'ptcc.plano_trabalho_entrega_id',
                DB::raw('COALESCE(u.nome_social, u.nome) as participante'),
                DB::raw(EsforcoPlanoTrabalhoSqlSupport::chdPtSql() . ' as chd'),
                DB::raw(EsforcoPlanoTrabalhoSqlSupport::diasPeriodoSql('cons.data_fim', 'cons.data_inicio') . ' as dias_pa'),
                'pt.id as plano_trabalho_id',
                'pt.numero as plano_trabalho_numero',
                'pt.carga_horaria',
                'pt.data_inicio as pt_data_inicio',
                'pt.data_fim as pt_data_fim',
                'cons.data_inicio as periodo_inicio',
                'cons.data_fim as periodo_fim',
                'pte.forca_trabalho',
            )
            ->get();

        return $rows->map(function ($r) {
            $esforcoBase = (float) $r->chd * (float) $r->dias_pa;
            $realizado = round($esforcoBase * (float) $r->esforco_executado / 100, 1);
            $planejado = $r->plano_trabalho_entrega_id !== null
                ? round($esforcoBase * (float) $r->forca_trabalho / 100, 1)
                : null;

            return [
                'id' => $r->id,
                'participante' => $r->participante,
                'plano_trabalho_id' => $r->plano_trabalho_id,
                'plano_trabalho_numero' => (int) $r->plano_trabalho_numero,
                'pt_data_inicio' => $r->pt_data_inicio,
                'pt_data_fim' => $r->pt_data_fim,
                'periodo_inicio' => $r->periodo_inicio,
                'periodo_fim' => $r->periodo_fim,
                'esforco_planejado' => $planejado,
                'esforco_realizado' => $realizado,
                'conteudo' => $r->descricao,
                'registrado_at' => $r->registrado_at,
            ];
        })->all();
    }

    /**
     * #2676 RN08/RN09: participantes que possuem ou possuíram contribuição de execução
     * registrada vinculada à entrega — alimenta o filtro por Participante da modal.
     * Mesmo filtro de status de PA de registrosExecucaoIndividuais (CONCLUIDO/AVALIADO),
     * para listar apenas quem tem algum registro visível no modal.
     *
     * @return array<int, array{usuario_id: string, nome: string}>
     */
    public function participantesComRegistroIndividual(string $entregaId): array
    {
        $rows = DB::table('planos_trabalhos_consolidacoes_contribuicoes as ptcc')
            ->join('planos_trabalhos_consolidacoes as cons', 'cons.id', '=', 'ptcc.plano_trabalho_consolidacao_id')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'cons.plano_trabalho_id')
            ->join('usuarios as u', 'u.id', '=', 'pt.usuario_id')
            ->where('ptcc.plano_entrega_entrega_id', $entregaId)
            ->whereNull('ptcc.deleted_at')
            ->whereNotNull('ptcc.registrado_at')
            ->whereNull('cons.deleted_at')
            ->whereNull('pt.deleted_at')
            ->whereIn('cons.status', EsforcoPlanoTrabalhoSqlSupport::paStatusExecucaoContabilizada())
            ->orderBy('u.nome')
            ->select('u.id as usuario_id', DB::raw('COALESCE(u.nome_social, u.nome) as nome'))
            ->distinct()
            ->get();

        return $rows->map(fn ($r) => [
            'usuario_id' => $r->usuario_id,
            'nome' => $r->nome,
        ])->all();
    }

    /**
     * #2431 RN40: agentes elegíveis a Ponto Focal de uma entrega — agentes públicos
     * com vínculo LOTADO, COLABORADOR (vinculados) ou GESTOR_DELEGADO (delegados) na
     * unidade responsável pela entrega. Ignora vínculos/usuários soft-deleted.
     *
     * @return LengthAwarePaginator<object{id: string, nome: string}>
     */
    public function usuariosElegiveisPontoFocal(string $unidadeId, ElegiveisPontoFocalQueryDTO $query): LengthAwarePaginator
    {
        $base = DB::table('unidades_integrantes as ui')
            ->join('unidades_integrantes_atribuicoes as uia', 'uia.unidade_integrante_id', '=', 'ui.id')
            ->join('usuarios as u', 'u.id', '=', 'ui.usuario_id')
            ->where('ui.unidade_id', $unidadeId)
            ->whereIn('uia.atribuicao', ['LOTADO', 'COLABORADOR', 'GESTOR_DELEGADO'])
            ->whereNull('ui.deleted_at')
            ->whereNull('uia.deleted_at')
            ->whereNull('u.deleted_at');

        if ($query->termo !== null) {
            $base->where('u.nome', 'like', '%' . $query->termo . '%');
        }

        return $base
            ->select('u.id', DB::raw('COALESCE(u.nome_social, u.nome) as nome'))
            ->distinct()
            ->orderBy('u.nome')
            ->paginate(perPage: $query->perPage, columns: ['u.id', DB::raw('COALESCE(u.nome_social, u.nome) as nome')], pageName: 'page', page: $query->page);
    }

    public function isUsuarioElegivelPontoFocal(string $unidadeId, string $usuarioId): bool
    {
        return DB::table('unidades_integrantes as ui')
            ->join('unidades_integrantes_atribuicoes as uia', 'uia.unidade_integrante_id', '=', 'ui.id')
            ->where('ui.unidade_id', $unidadeId)
            ->where('ui.usuario_id', $usuarioId)
            ->whereIn('uia.atribuicao', ['LOTADO', 'COLABORADOR', 'GESTOR_DELEGADO'])
            ->whereNull('ui.deleted_at')
            ->whereNull('uia.deleted_at')
            ->exists();
    }

    public function listarPorPlano(string $planoEntregaId): array
    {
        return $this->query()
            ->where('plano_entrega_id', $planoEntregaId)
            ->orderBy('descricao_entrega')
            ->get(['id', 'descricao_entrega', 'descricao'])
            ->map(static fn (PlanoEntregaEntrega $e): array => [
                'id' => (string) $e->id,
                'nome' => (string) ($e->descricao ?: $e->descricao_entrega),
            ])
            ->all();
    }

    public function dadosEncadeamento(array $entregaIds): array
    {
        if ($entregaIds === []) {
            return [];
        }

        $entregas = $this->query()
            ->with(['unidade:id,sigla,nome', 'planoEntrega:id,nome'])
            ->whereIn('id', $entregaIds)
            ->get();

        $resultado = [];
        foreach ($entregas as $entrega) {
            $unidadeNome = $entrega->unidade
                ? trim(($entrega->unidade->sigla ? $entrega->unidade->sigla.' - ' : '').(string) $entrega->unidade->nome)
                : '';
            $planoNome = (string) ($entrega->planoEntrega?->nome ?? '');
            $entregaNome = (string) ($entrega->descricao ?: $entrega->descricao_entrega);

            $cadeia = array_values(array_filter(
                [$unidadeNome, $planoNome, $entregaNome],
                static fn (string $n): bool => $n !== '',
            ));

            $etiquetas = is_array($entrega->etiquetas) ? $entrega->etiquetas : [];

            $resultado[(string) $entrega->id] = [
                'cadeia' => $cadeia,
                'nome' => $entregaNome,
                'etiqueta' => $this->primeiraEtiqueta($etiquetas),
                'unidade_id' => (string) $entrega->unidade_id,
            ];
        }

        return $resultado;
    }

    public function idsForaDasUnidades(array $entregaIds, array $unidadeIdsElegiveis): array
    {
        if ($entregaIds === []) {
            return [];
        }

        if ($unidadeIdsElegiveis === []) {
            return array_values($entregaIds);
        }

        $elegiveis = $this->query()
            ->whereIn('id', $entregaIds)
            ->whereIn('unidade_id', $unidadeIdsElegiveis)
            ->pluck('id')
            ->map(static fn ($v): string => (string) $v)
            ->all();

        return array_values(array_diff($entregaIds, $elegiveis));
    }

    /**
     * Primeira etiqueta legível de uma lista (string direta ou {texto|nome|label}).
     *
     * @param array<int|string, mixed> $etiquetas
     */
    private function primeiraEtiqueta(array $etiquetas): ?string
    {
        foreach ($etiquetas as $etiqueta) {
            if (is_string($etiqueta) && $etiqueta !== '') {
                return $etiqueta;
            }

            if (is_array($etiqueta)) {
                $texto = $etiqueta['texto'] ?? $etiqueta['nome'] ?? $etiqueta['label'] ?? $etiqueta['value'] ?? null;
                if (is_string($texto) && $texto !== '') {
                    return $texto;
                }
            }

            if (is_object($etiqueta)) {
                $texto = $etiqueta->texto ?? $etiqueta->nome ?? $etiqueta->label ?? $etiqueta->value ?? null;
                if (is_string($texto) && $texto !== '') {
                    return $texto;
                }
            }
        }

        return null;
    }
}
