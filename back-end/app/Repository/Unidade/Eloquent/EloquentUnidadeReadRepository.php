<?php

declare(strict_types=1);

namespace App\Repository\Unidade\Eloquent;

use App\Cache\GestorHierarquiaCache;
use App\Models\Unidade;
use App\Models\Usuario;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\Unidade\Contracts\UnidadeReadRepositoryContract;
use App\V2\PlanoTrabalho\Documento\TCR\DTOs\AssinaturaHierarquiaDTO;
use App\V2\Unidade\DTOs\UnidadeBuscaDTO;
use App\V2\Unidade\DTOs\UnidadeIndexDTO;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;

/**
 * @extends AbstractEloquentReadRepository<Unidade>
 */
class EloquentUnidadeReadRepository extends AbstractEloquentReadRepository implements UnidadeReadRepositoryContract
{
    public function __construct(Unidade $model)
    {
        $this->model = $model;
    }

    public function hasUsuarioLotacao(string $unidadeId, string $usuarioId, bool $subordinadas = true): bool
    {
        $areasTrabalhoWhere = $this->getAreasTrabalhoWhereClause($usuarioId, $subordinadas);
        return $this->query()->where("id", $unidadeId)
            ->whereRaw($areasTrabalhoWhere)
            ->exists();
    }

    public function isUsuarioGestorRecursivo(string $unidadeId, string $usuarioId, bool $incluirDelegado = true): bool
    {
        $exclude = $incluirDelegado ? [] : ['delegado'];

        $unidadesGeridas = GestorHierarquiaCache::getUnidadesGeridas(
            $usuarioId,
            fn () => $this->getUnidadesGerenciadas($usuarioId, $exclude)->pluck('id')->all(),
            $incluirDelegado,
        );

        if (in_array($unidadeId, $unidadesGeridas, true)) {
            return true;
        }

        foreach ($unidadesGeridas as $unidadeGeridaId) {
            $subordinadas = GestorHierarquiaCache::getSubordinadasRecursivas(
                $unidadeGeridaId,
                fn () => $this->getSubordinadasRecursivasIds([$unidadeGeridaId]),
            );

            if (in_array($unidadeId, $subordinadas, true)) {
                return true;
            }
        }

        return false;
    }

    public function isUsuarioGestorDaUnidade(string $unidadeId, string $usuarioId): bool
    {
        $result = $this->model->getConnection()->select("
            SELECT COUNT(*) as count
            FROM unidades_integrantes ui
            INNER JOIN unidades_integrantes_atribuicoes uia ON uia.unidade_integrante_id = ui.id
            WHERE ui.unidade_id = ?
              AND ui.usuario_id = ?
              AND uia.atribuicao IN ('GESTOR', 'GESTOR_SUBSTITUTO', 'GESTOR_DELEGADO')
              AND ui.deleted_at IS NULL
              AND uia.deleted_at IS NULL
        ", [$unidadeId, $usuarioId]);

        return $result[0]->count > 0;
    }

    public function isUsuarioGestorTitularDaUnidade(string $unidadeId, string $usuarioId): bool
    {
        $result = $this->model->getConnection()->select("
            SELECT COUNT(*) as count
            FROM unidades_integrantes ui
            INNER JOIN unidades_integrantes_atribuicoes uia ON uia.unidade_integrante_id = ui.id
            WHERE ui.unidade_id = ?
              AND ui.usuario_id = ?
              AND uia.atribuicao = 'GESTOR'
              AND ui.deleted_at IS NULL
              AND uia.deleted_at IS NULL
        ", [$unidadeId, $usuarioId]);

        return $result[0]->count > 0;
    }

    public function isUsuarioGestorSubstitutoDaUnidade(string $unidadeId, string $usuarioId): bool
    {
        return $this->usuarioPossuiAtribuicaoNaUnidade($unidadeId, $usuarioId, ['GESTOR_SUBSTITUTO']);
    }

    public function isUsuarioGestorDelegadoDaUnidade(string $unidadeId, string $usuarioId): bool
    {
        return $this->usuarioPossuiAtribuicaoNaUnidade($unidadeId, $usuarioId, ['GESTOR_DELEGADO']);
    }

    public function isUsuarioChefiaDaUnidade(string $unidadeId, string $usuarioId): bool
    {
        return $this->usuarioPossuiAtribuicaoNaUnidade($unidadeId, $usuarioId, ['GESTOR', 'GESTOR_SUBSTITUTO']);
    }

    public function getHierarquiaAssinatura(string $unidadeId, string $participanteId, string $assinanteId): AssinaturaHierarquiaDTO
    {
        $sql = <<<SQL
            SELECT
                MAX(CASE WHEN ui.usuario_id = ? AND uia.atribuicao = 'GESTOR' THEN 1 ELSE 0 END) as participante_gestor_titular,
                MAX(CASE WHEN ui.usuario_id = ? AND uia.atribuicao = 'GESTOR_SUBSTITUTO' THEN 1 ELSE 0 END) as participante_gestor_substituto,
                MAX(CASE WHEN ui.usuario_id = ? AND uia.atribuicao = 'GESTOR_DELEGADO' THEN 1 ELSE 0 END) as participante_gestor_delegado,
                MAX(CASE WHEN ui.usuario_id = ? AND uia.atribuicao IN ('GESTOR', 'GESTOR_SUBSTITUTO', 'GESTOR_DELEGADO') THEN 1 ELSE 0 END) as participante_gestor,
                MAX(CASE WHEN ui.usuario_id = ? AND uia.atribuicao = 'GESTOR' THEN 1 ELSE 0 END) as assinante_gestor_titular,
                MAX(CASE WHEN ui.usuario_id = ? AND uia.atribuicao = 'GESTOR_SUBSTITUTO' THEN 1 ELSE 0 END) as assinante_gestor_substituto
            FROM unidades_integrantes ui
            INNER JOIN unidades_integrantes_atribuicoes uia ON uia.unidade_integrante_id = ui.id
            WHERE ui.unidade_id = ?
              AND ui.usuario_id IN (?, ?)
              AND ui.deleted_at IS NULL
              AND uia.deleted_at IS NULL
        SQL;

        $row = $this->model->getConnection()->select($sql, [
            $participanteId,
            $participanteId,
            $participanteId,
            $participanteId,
            $assinanteId,
            $assinanteId,
            $unidadeId,
            $participanteId,
            $assinanteId,
        ])[0];

        return new AssinaturaHierarquiaDTO(
            participanteGestor: (bool) $row->participante_gestor,
            participanteGestorTitular: (bool) $row->participante_gestor_titular,
            participanteGestorSubstituto: (bool) $row->participante_gestor_substituto,
            participanteGestorDelegado: (bool) $row->participante_gestor_delegado,
            assinanteGestorTitular: (bool) $row->assinante_gestor_titular,
            assinanteGestorSubstituto: (bool) $row->assinante_gestor_substituto,
        );
    }

    private function usuarioPossuiAtribuicaoNaUnidade(string $unidadeId, string $usuarioId, array $atribuicoes): bool
    {
        $placeholders = implode(', ', array_fill(0, count($atribuicoes), '?'));

        $result = $this->model->getConnection()->select("
            SELECT COUNT(*) as count
            FROM unidades_integrantes ui
            INNER JOIN unidades_integrantes_atribuicoes uia ON uia.unidade_integrante_id = ui.id
            WHERE ui.unidade_id = ?
              AND ui.usuario_id = ?
              AND uia.atribuicao IN ($placeholders)
              AND ui.deleted_at IS NULL
              AND uia.deleted_at IS NULL
        ", array_merge([$unidadeId, $usuarioId], $atribuicoes));

        return $result[0]->count > 0;
    }

    /**
     * Helper to generate the raw where clause for areas de trabalho
     */
    public function getAreasTrabalhoWhereClause(string $usuarioId, bool $subordinadas, string $prefix = ""): string
    {
        $where = [];
        $prefix = empty($prefix) ? "" : $prefix . ".";
        $usuario = Usuario::find($usuarioId);

        if (!$usuario) {
            return "false";
        }

        foreach ($usuario->areasTrabalho as $lotacao) {
            $where[] = $prefix . "id = '" . $lotacao->unidade_id . "'";
            if ($subordinadas)
                $where[] = $prefix . "path like '%" . $lotacao->unidade_id . "%'";
        }
        $result = implode(" OR ", $where);
        return empty($result) ? "false" : "(" . $result . ")";
    }

    public function findByCodigo(string $codigo): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()->where('codigo', $codigo)->first();
        return $unidade;
    }


    public function findByCodigoOrgao(string $codigoOrgao, string $codigo): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()
            ->where('codigo_orgao', $codigoOrgao)
            ->where('codigo', $codigo)
            ->first();

        return $unidade;
    }

    public function findAllByCodigoOrgaoCodigos(string $codigoOrgao, array $codigos): Collection
    {
        $codigos = array_values(array_unique(array_filter($codigos, static fn (string $codigo): bool => $codigo !== '')));

        if ($codigos === []) {
            return $this->model->newCollection();
        }

        return $this->query()
            ->where('codigo_orgao', $codigoOrgao)
            ->whereIn('codigo', $codigos)
            ->get();
    }

    public function findByCodigoWithPai(string $codigo): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()
            ->with('unidadePai')
            ->where('codigo', $codigo)
            ->first();

        return $unidade;
    }

    public function findByCodigoOrgaoWithPai(string $codigoOrgao, string $codigo): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()
            ->with('unidadePai')
            ->where('codigo_orgao', $codigoOrgao)
            ->where('codigo', $codigo)
            ->first();

        return $unidade;
    }

    public function findByIdForUpdate(string|int $id): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()
            ->whereKey($id)
            ->lockForUpdate()
            ->first();

        return $unidade;
    }

    public function findAllAtivasComCodigoByCodigoOrgao(string $codigoOrgao): Collection
    {
        return $this->query()
            ->where('codigo_orgao', $codigoOrgao)
            ->whereNotNull('codigo')
            ->where('codigo', '<>', '')
            ->whereNull('data_inativacao')
            ->get();
    }

    public function findAllSemInicioInativacaoByCodigoOrgaoCodigo(string $codigoOrgao, string $codigo): Collection
    {
        return $this->query()
            ->where('codigo_orgao', $codigoOrgao)
            ->where('codigo', $codigo)
            ->whereNull('data_inicio_inativacao')
            ->whereNull('data_inativacao')
            ->get();
    }

    public function findAllPendentesInativacaoByCodigoOrgaoAte(string $codigoOrgao, CarbonInterface $dataLimite): Collection
    {
        return $this->query()
            ->where('codigo_orgao', $codigoOrgao)
            ->whereNotNull('data_inicio_inativacao')
            ->where('data_inicio_inativacao', '<=', $dataLimite)
            ->whereNotNull('codigo')
            ->where('codigo', '<>', '')
            ->whereNull('data_inativacao')
            ->get();
    }

    public function getUnidadesGerenciadas(string $usuarioId, array $exclude = []): Collection
    {
        return $this->query()
            ->where(function ($q) use ($usuarioId, $exclude) {
                $q->whereHas('gestor', fn($q) => $q->where('usuario_id', $usuarioId));

                if (!in_array('substituto', $exclude)) {
                    $q->orWhereHas('gestoresSubstitutos', fn($q) => $q->where('usuario_id', $usuarioId));
                }

                if (!in_array('delegado', $exclude)) {
                    $q->orWhereHas('gestoresDelegados', fn($q) => $q->where('usuario_id', $usuarioId));
                }
            })
            ->get();
    }

    public function getSubordinadas(array $ids): Collection
    {
        return $this->query()->whereIn('unidade_pai_id', $ids)->get();
    }

    /** @return string[] */
    public function getUnidadesComAtribuicaoIds(string $usuarioId): array
    {
        $rows = $this->model->getConnection()->select("
            SELECT DISTINCT ui.unidade_id
            FROM unidades_integrantes ui
            INNER JOIN unidades_integrantes_atribuicoes uia ON uia.unidade_integrante_id = ui.id
            WHERE ui.usuario_id = ?
              AND ui.deleted_at IS NULL
              AND uia.deleted_at IS NULL
        ", [$usuarioId]);

        return array_map(fn ($row) => $row->unidade_id, $rows);
    }

    /**
     * @return Collection<int, Unidade>
     */
    public function buscarResumoPorIds(array $ids): Collection
    {
        if (empty($ids)) {
            return $this->model->newCollection();
        }

        /** @var Collection<int, Unidade> $unidades */
        $unidades = $this->query()
            ->select('id', 'sigla', 'nome')
            ->whereIn('id', $ids)
            ->orderBy('sigla')
            ->get();

        return $unidades;
    }

    public function buscarResumoExecutorasPorIds(array $ids): Collection
    {
        if (empty($ids)) {
            return $this->model->newCollection();
        }

        /** @var Collection<int, Unidade> $unidades */
        $unidades = $this->query()
            ->select('id', 'sigla', 'nome')
            ->whereIn('id', $ids)
            ->where('executora', true)
            ->whereNull('data_inativacao')
            ->orderBy('sigla')
            ->get();

        return $unidades;
    }

    public function getSubordinadasRecursivas(array $ids): Collection
    {
        $resultIds = $this->getSubordinadasRecursivasIds($ids);

        if (empty($resultIds)) {
            return $this->model->newCollection();
        }

        return $this->query()->whereIn('id', $resultIds)->get();
    }

    /** @return string[] */
    public function getSubordinadasRecursivasIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $subordinadaIds = $this->model->getConnection()->select("
            WITH RECURSIVE subordinadas AS (
                SELECT id, unidade_pai_id
                FROM unidades
                WHERE unidade_pai_id IN ($placeholders)

                UNION ALL

                SELECT u.id, u.unidade_pai_id
                FROM unidades u
                INNER JOIN subordinadas s ON u.unidade_pai_id = s.id
            )
            SELECT id FROM subordinadas
        ", $ids);

        return array_map(fn ($row) => $row->id, $subordinadaIds);
    }

    /**
     * @param string[] $ids
     * @return list<string>
     */
    public function idsNaHierarquiaDe(array $ids): array
    {
        return array_values(array_unique(array_merge($ids, $this->getSubordinadasRecursivasIds($ids))));
    }

    /** @return list<string> */
    public function getGerenciadasComSubordinadasIds(string $usuarioId): array
    {
        $gerenciadasIds = $this->getUnidadesGerenciadas($usuarioId)->pluck('id');
        $subordinadasIds = $this->getSubordinadasRecursivas($gerenciadasIds->all())->pluck('id');

        return $gerenciadasIds
            ->merge($subordinadasIds)
            ->unique()
            ->values()
            ->all();
    }

    public function existsByCodigo(string $codigo): bool
    {
        return $this->query()->where('codigo', $codigo)->exists();
    }

    public function existsByCodigoOrgao(string $codigoOrgao, string $codigo): bool
    {
        return $this->query()
            ->where('codigo_orgao', $codigoOrgao)
            ->where('codigo', $codigo)
            ->exists();
    }

    public function findBySigla(string $sigla): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()->where('sigla', $sigla)->first();
        return $unidade;
    }

    public function findById(string|int $id): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()->find($id);
        return $unidade;
    }

    public function index(UnidadeIndexDTO $dto): LengthAwarePaginator
    {
        $query = $this->query()->select('id', 'nome', 'codigo', 'sigla');

        if ($dto->termo) {
            $termoLower = mb_strtolower($dto->termo);
            $query->where(function ($q) use ($termoLower) {
                $q->whereRaw('LOWER(nome) like ?', ["%{$termoLower}%"])
                  ->orWhereRaw('LOWER(codigo) like ?', ["%{$termoLower}%"])
                  ->orWhereRaw('LOWER(sigla) like ?', ["%{$termoLower}%"]);
            });
        }

        $query->orderBy('sigla', 'asc');

        return $query->paginate($dto->perPage, ['*'], 'page', $dto->page);
    }

    public function findWithPlanosTrabalhoAtividades(string|int $id): ?Unidade
    {
        /** @var Unidade|null $unidade */
        $unidade = $this->query()
            ->with(['planosTrabalho', 'planosTrabalho.atividades'])
            ->where('id', $id)
            ->first();

        return $unidade;
    }

    /** @return string[] IDs da raiz até a unidade informada */
    public function linhaAscendente(string $unidadeId): array
    {
        $rows = DB::select(<<<SQL
            WITH RECURSIVE ascendentes AS (
                SELECT id, unidade_pai_id
                FROM unidades WHERE id = ? AND deleted_at IS NULL
                UNION ALL
                SELECT u.id, u.unidade_pai_id
                FROM unidades u
                INNER JOIN ascendentes a ON u.id = a.unidade_pai_id
                WHERE u.deleted_at IS NULL
            )
            SELECT id FROM ascendentes
        SQL, [$unidadeId]);

        return array_reverse(array_column($rows, 'id'));
    }

    public function findAllWhere(array $criteria): SupportCollection
    {
        return parent::findAllWhere($criteria);
    }

    /**
     * @inheritDoc
     */
    public function buscarComLocalidade(array $unidadeIds): SupportCollection
    {
        return $this->model->newQuery()
            ->select('unidades.id', 'unidades.entidade_id', 'unidades.cidade_id', 'cidades.uf')
            ->leftJoin('cidades', 'cidades.id', '=', 'unidades.cidade_id')
            ->whereIn('unidades.id', $unidadeIds)
            ->get()
            ->toBase()
            ->keyBy('id');
    }

    public function findRaiz(): ?Unidade
    {
        return $this->model->newQuery()
            ->whereNull('unidade_pai_id')
            ->whereNull('deleted_at')
            ->first();
    }

    public function listarComPlanoEntrega(array $unidadeIds): array
    {
        if ($unidadeIds === []) {
            return [];
        }

        return $this->query()
            ->whereIn('id', $unidadeIds)
            ->whereHas('planosEntrega')
            ->orderBy('sigla')
            ->get(['id', 'sigla', 'nome'])
            ->map(static fn (Unidade $u): array => [
                'id' => (string) $u->id,
                'nome' => trim(($u->sigla ? $u->sigla.' - ' : '').(string) $u->nome),
            ])
            ->all();
    }

    /**
     * @return Collection<int, Unidade>
     */
    public function findAllComCodigo(): Collection
    {
        /** @var Collection<int, Unidade> */
        return $this->query()
            ->whereNotNull('codigo')
            ->where('codigo', '!=', '')
            ->without(['gestor', 'gestoresSubstitutos'])
            ->select(['id', 'codigo', 'nome', 'sigla', 'path', 'unidade_pai_id', 'cidade_id', 'entidade_id'])
            ->get();
    }
}
