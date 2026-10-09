<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Eloquent;

use App\Models\PlanoEntregaEntrega;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaEntrega>
 */
class EloquentPlanoEntregaEntregaReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaEntregaReadRepositoryContract
{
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
            ->select('sj.codigo', 'sj.justificativa', 'sj.created_at as data_hora', 'u.nome as responsavel')
            ->get();

        return $rows->map(fn ($r) => [
            'codigo' => $r->codigo,
            'justificativa' => $r->justificativa,
            'data_hora' => $r->data_hora,
            'responsavel' => $r->responsavel,
        ])->all();
    }

    public function findAllByPlanoComVinculos(string $planoEntregaId): \Illuminate\Database\Eloquent\Collection
    {
        return $this->query()
            ->where('plano_entrega_id', $planoEntregaId)
            ->with(['objetivos', 'processos'])
            ->orderBy('created_at')
            ->get();
    }

    public function findByIdComRelacoes(string $id, string $planoEntregaId): ?Model
    {
        /** @var \App\Models\PlanoEntregaEntrega|null */
        return $this->query()
            ->where('id', $id)
            ->where('plano_entrega_id', $planoEntregaId)
            ->with(['unidade:id,sigla,nome', 'planoEntrega:id,numero', 'pontoFocal:id,nome', 'entrega:id,tipo_indicador'])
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

    /**
     * Resumo escalar da entrega em uma única consulta: esforço planejado/realizado
     * (soma ponderada dos PTs vinculados) e flags de vínculo com planejamento e
     * cadeia de valor (via EXISTS correlacionado, respeitando soft-deletes).
     */
    public function resumoEscalarEntrega(string $entregaId): ResumoEntregaDTO
    {
        $row = DB::table('planos_trabalhos_entregas as pte')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->where('pte.plano_entrega_entrega_id', $entregaId)
            ->whereNull('pte.deleted_at')
            ->whereNull('pt.deleted_at')
            ->selectRaw('COALESCE(SUM(pt.carga_horaria * pte.forca_trabalho / 100), 0) as planejado')
            ->selectRaw('COALESCE(SUM(pt.carga_horaria * pte.esforco_executado / 100), 0) as realizado')
            ->selectRaw('EXISTS(
                SELECT 1 FROM planos_entregas_entregas_objetivos peo
                WHERE peo.entrega_id = ? AND peo.deleted_at IS NULL
            ) as vinculo_planejamento', [$entregaId])
            ->selectRaw('EXISTS(
                SELECT 1 FROM planos_entregas_entregas_processos pep
                WHERE pep.entrega_id = ? AND pep.deleted_at IS NULL
            ) as vinculo_cadeia_valor', [$entregaId])
            ->first();

        return new ResumoEntregaDTO(
            esforcoPlanejado: (float) ($row->planejado ?? 0),
            esforcoRealizado: (float) ($row->realizado ?? 0),
            vinculoPlanejamento: (bool) ($row->vinculo_planejamento ?? false),
            vinculoCadeiaValor: (bool) ($row->vinculo_cadeia_valor ?? false),
        );
    }

    /**
     * Participantes com contribuição vinculada à entrega (avatares do resumo executivo).
     *
     * @return array<int, array{usuario_id: string, nome: string, plano_trabalho_id: string}>
     */
    public function participantesDaEntrega(string $entregaId): array
    {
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
                ORDER BY pt2.data_inicio DESC, pt2.created_at DESC
                LIMIT 1
            )', [$entregaId])
            ->orderBy('u.nome')
            ->select('u.id as usuario_id', 'u.nome', 'pt.id as plano_trabalho_id', 'pt.numero as plano_trabalho_numero')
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
     * Contribuições individuais: último PT pactuado de cada participante vinculado à entrega.
     * Esforço planejado = carga_horaria * forca_trabalho / 100; realizado = carga_horaria * esforco_executado / 100.
     *
     * @return array<int, array<string, mixed>>
     */
    public function contribuicoesIndividuais(string $entregaId): array
    {
        $rows = DB::table('planos_trabalhos_entregas as pte')
            ->join('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->join('usuarios as u', 'u.id', '=', 'pt.usuario_id')
            ->join('unidades as un', 'un.id', '=', 'pt.unidade_id')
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
                ORDER BY pt2.data_inicio DESC, pt2.created_at DESC
                LIMIT 1
            )', [$entregaId])
            ->orderBy('u.nome')
            ->select(
                'u.nome as participante',
                'pt.id as plano_trabalho_id',
                'pt.numero as plano_trabalho_numero',
                'pt.status',
                'pt.data_inicio',
                'pt.data_fim',
                'un.sigla as unidade_sigla',
                'pt.carga_horaria',
                'pte.forca_trabalho',
                'pte.esforco_executado',
            )
            ->distinct()
            ->get();

        return $rows->map(function ($r) {
            $planejado = round((float) $r->carga_horaria * (float) $r->forca_trabalho / 100, 1);
            $realizado = round((float) $r->carga_horaria * (float) $r->esforco_executado / 100, 1);

            return [
                'participante' => $r->participante,
                'plano_trabalho_id' => $r->plano_trabalho_id,
                'plano_trabalho_numero' => (int) $r->plano_trabalho_numero,
                'status' => $r->status,
                'data_inicio' => $r->data_inicio,
                'data_fim' => $r->data_fim,
                'unidade_sigla' => $r->unidade_sigla,
                'esforco_planejado' => $planejado,
                'esforco_realizado' => $realizado,
            ];
        })->all();
    }

    /**
     * #2431 RN40: agentes elegíveis a Ponto Focal de uma entrega — agentes públicos
     * com vínculo LOTADO, COLABORADOR (vinculados) ou GESTOR_DELEGADO (delegados) na
     * unidade responsável pela entrega. Ignora vínculos/usuários soft-deleted.
     *
     * @return array{items: array<int, array{id: string, nome: string}>, total: int}
     */
    public function usuariosElegiveisPontoFocal(string $unidadeId, ElegiveisPontoFocalQueryDTO $query): array
    {
        $base = DB::table('unidades_integrantes as ui')
            ->join('unidades_integrantes_atribuicoes as uia', 'uia.unidade_integrante_id', '=', 'ui.id')
            ->join('usuarios as u', 'u.id', '=', 'ui.usuario_id')
            ->where('ui.unidade_id', $unidadeId)
            ->whereIn('uia.atribuicao', ['LOTADO', 'COLABORADOR', 'GESTOR_DELEGADO'])
            ->whereNull('ui.deleted_at')
            ->whereNull('uia.deleted_at')
            ->whereNull('u.deleted_at');

        if ($query->search !== null) {
            $base->where('u.nome', 'like', '%' . $query->search . '%');
        }

        $total = (clone $base)->distinct()->count('u.id');

        $offset = ($query->page - 1) * $query->perPage;
        $rows = $base
            ->orderBy('u.nome')
            ->select('u.id', 'u.nome')
            ->distinct()
            ->offset($offset)
            ->limit($query->perPage)
            ->get();

        return [
            'items' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'nome' => $r->nome,
            ])->all(),
            'total' => $total,
        ];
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
                'nome' => (string) ($e->descricao_entrega ?: $e->descricao),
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
            $entregaNome = (string) ($entrega->descricao_entrega ?: $entrega->descricao);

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
