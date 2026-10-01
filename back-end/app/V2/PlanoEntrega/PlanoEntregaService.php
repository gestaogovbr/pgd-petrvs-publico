<?php

namespace App\V2\PlanoEntrega;

use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaLinhaResumoDTO;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaSituacaoPolicy;
use App\V2\PlanoEntrega\Historico\HistoricoPlanoDataProvider;
use App\V2\PlanoEntrega\Validators\PlanoEntregaIndexValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaStoreValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use App\Enums\EntregaSituacao;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanoEntregaService
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaIndexValidator $indexValidator,
        private readonly PlanoEntregaStoreValidator $storeValidator,
        private readonly PlanoEntregaAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaEntregaSituacaoPolicy $situacaoPolicy,
        private readonly HistoricoPlanoDataProvider $historicoDataProvider,
        private readonly PlanoEntregaEntregaRepository $planoEntregaEntregaRepository,
    ) {}

    public function store(array $data): PlanoEntrega
    {
        $dto = PlanoEntregaStoreDTO::fromArray($data, Auth::id());

        $this->storeValidator->validarAutorizacao($dto);
        $this->storeValidator->validar($dto);

        return DB::transaction(function () use ($dto) {
            $plano = $this->planoEntregaRepository->create($dto->toArray());

            // #2461/#2498: toda transição de status do PE passa pelo StatusTemplate.
            StatusTemplate::incluido($plano);

            return $plano;
        });
    }

    /**
     * @return array{plano: PlanoEntrega, indicadores: array<string, mixed>, avaliacao: ?array<string, mixed>, permissoes: array<string, bool>}
     */
    public function show(string $id): array
    {
        $usuarioId = (string) Auth::id();
        $plano = $this->authorizationValidator->autorizarLeitura($id, $usuarioId);

        $indicadores = $this->planoEntregaRepository->buscarIndicadores($id);
        $avaliacao = $this->planoEntregaRepository->buscarAvaliacao($id);

        return [
            'plano' => $plano,
            'indicadores' => $indicadores->toArray(),
            'avaliacao' => $avaliacao?->toArray(),
            'permissoes' => [
                'pode_gerir' => $this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioId, true),
                'pode_homologar_avaliar' => $this->unidadeRepository->isUsuarioChefiaEmUnidadeSuperior($plano->unidade_id, $usuarioId),
            ],
        ];
    }

    /**
     * #2461 RN64: notas possíveis para avaliar o PE (escala do regramento).
     *
     * @return array<int, array<string, mixed>>
     */
    public function notasAvaliacao(string $id): array
    {
        $usuarioId = (string) Auth::id();
        $this->authorizationValidator->autorizarLeitura($id, $usuarioId);

        return $this->planoEntregaRepository->buscarNotasAvaliacao($id);
    }

    /**
     * #2461 RN66-69: histórico do PE (log-lite) a partir da auditoria do PE e de
     * suas Entregas. Carregado sob demanda (endpoint dedicado) para não onerar o
     * show com a consulta à tabela audits, que pode ser volumosa.
     *
     * @return array<int, array<string, mixed>>
     */
    public function historico(string $id): array
    {
        $usuarioId = (string) Auth::id();
        $plano = $this->authorizationValidator->autorizarLeitura($id, $usuarioId);

        return $this->historicoDataProvider->historico($plano);
    }

    public function index(array $data): LengthAwarePaginator
    {
        $filtro = PlanoEntregaIndexDTO::fromRequest($data, Auth::id());
        $filtro = $this->indexValidator->validar($filtro);

        if ($filtro->subordinadas && $filtro->unidadesId) {
            $idsBase = $filtro->unidadesId;
            $subordinadasIds = $this->unidadeRepository
                ->getSubordinadasRecursivas($idsBase)
                ->pluck('id')
                ->toArray();
            $filtro = $filtro->withUnidadesId(array_values(array_unique(array_merge($idsBase, $subordinadasIds))));
        }

        $result = $this->planoEntregaRepository->buscarPlanosEntregaListagem($filtro);

        $this->enriquecerComDadosGerenciais($result);

        return $result;
    }

    /**
     * Enriquece um paginador de Planos de Entrega com os indicadores gerenciais do
     * contrato de listagem (planos_trabalho_count, esforco_total, esforco_realizado,
     * media_alcance_metas). Reutilizável pelos endpoints de pendência para que
     * retornem o MESMO contrato da listagem (PlanoEntregaListItem).
     *
     * @param LengthAwarePaginator<PlanoEntrega> $result
     */
    public function enriquecerComDadosGerenciais(LengthAwarePaginator $result): void
    {
        $ids = collect($result->items())->pluck('id')->all();

        if (empty($ids)) {
            return;
        }

        $planosTrabalhoMap = $this->planoEntregaRepository->planosTrabalhoCountPorPlanosEntrega($ids);
        $esforcoMap = $this->planoEntregaRepository->esforcoTotalPorPlanosEntrega($ids);
        $esforcoRealizadoMap = $this->planoEntregaRepository->esforcoRealizadoPorPlanosEntrega($ids);
        $mediaAlcanceMap = $this->planoEntregaRepository->mediaAlcanceMetasPorPlanosEntrega($ids);

        foreach ($result->items() as $plano) {
            $plano->planos_trabalho_count = $planosTrabalhoMap[$plano->id] ?? 0;
            $plano->esforco_total = $esforcoMap[$plano->id] ?? 0.0;
            $plano->esforco_realizado = $esforcoRealizadoMap[$plano->id] ?? 0.0;
            $plano->media_alcance_metas = $mediaAlcanceMap[$plano->id] ?? 0.0;
        }
    }

    public function buscarPorUnidade(PlanoEntregaBuscaDTO $dto): Collection
    {
        return $this->planoEntregaRepository->findAllByUnidadeId($dto->unidadeId, $dto->dataInicio, $dto->dataFim);
    }

    /**
     * #2461 RN43: retorna as entregas do plano no formato consolidado da tabela
     * da Tela Específica (uma linha por entrega, com esforços, meta, situação,
     * ponto focal, vínculos e participantes).
     *
     * @return array<int, array<string, mixed>>
     */
    /**
     * #2461 RN46-A: lista as Entregas que o usuário logado marcou para
     * Acompanhamento Especial (visão individual).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarAcompanhamentoEspecial(): array
    {
        return $this->planoEntregaEntregaRepository->listarEntregasAcompanhadas((string) Auth::id());
    }

    public function buscarEntregasPorPlano(PlanoEntregaEntregaBuscaDTO $dto): array
    {
        $linhas = $this->planoEntregaRepository->resumoEntregasPorPlano($dto->planoEntregaId);
        $participantesPorEntrega = $this->planoEntregaRepository->participantesPorPlano($dto->planoEntregaId);
        // #2461 RN45/46: marcação de Acompanhamento Especial é individual (por usuário logado).
        $acompanhadas = $this->planoEntregaEntregaRepository->entregasAcompanhadas((string) Auth::id(), $dto->planoEntregaId);
        $hoje = now();

        return array_map(function (array $linha) use ($participantesPorEntrega, $acompanhadas, $hoje) {
            $acompanhada = in_array($linha['id'], $acompanhadas, true);
            return $this->montarLinhaResumo($linha, $participantesPorEntrega[$linha['id']] ?? [], $acompanhada, $hoje)->toArray();
        }, $linhas);
    }

    /**
     * @param array<string, mixed> $linha
     * @param array<int, array{nome: string}> $participantes
     */
    private function montarLinhaResumo(array $linha, array $participantes, bool $acompanhamentoEspecial, \Carbon\CarbonInterface $hoje): EntregaLinhaResumoDTO
    {
        $meta = $this->decodeJson($linha['meta']);
        $realizado = $this->decodeJson($linha['realizado']);
        $progressoInicioJson = $this->decodeJson($linha['progresso_inicio'] ?? null);

        $tipoIndicador = ($linha['tipo_indicador'] ?? null) === 'PORCENTAGEM' ? 'PORCENTAGEM' : 'QUANTIDADE';
        $chave = $tipoIndicador === 'PORCENTAGEM' ? 'porcentagem' : 'quantitativo';

        $metaValor = (float) ($meta[$chave] ?? $meta['quantitativo'] ?? $meta['porcentagem'] ?? 0);
        $valorAtingido = (float) ($realizado[$chave] ?? $realizado['quantitativo'] ?? $realizado['porcentagem'] ?? 0);
        $progressoInicio = (float) ($progressoInicioJson[$chave] ?? $progressoInicioJson['quantitativo'] ?? $progressoInicioJson['porcentagem'] ?? 0);
        $percentual = $metaValor > 0 ? round($valorAtingido / $metaValor * 100, 1) : 0.0;

        $situacao = EntregaSituacao::from($linha['situacao']);

        return new EntregaLinhaResumoDTO(
            id: $linha['id'],
            nome: $linha['descricao_entrega'] ?? '',
            descricao: $linha['descricao'],
            dataInicio: $linha['data_inicio'],
            dataFim: $linha['data_fim'],
            tipoMeta: $tipoIndicador,
            metaValor: $metaValor,
            progressoInicio: $progressoInicio,
            valorAtingido: $valorAtingido,
            percentualAlcance: $percentual,
            esforcoPlanejado: round((float) $linha['esforco_planejado'], 1),
            esforcoRealizado: round((float) $linha['esforco_realizado'], 1),
            repeticaoAtiva: (bool) $linha['repeticao_ativa'],
            vinculoPlanejamento: (bool) $linha['vinculo_planejamento'],
            vinculoCadeiaValor: (bool) $linha['vinculo_cadeia_valor'],
            vinculoEntregaSuperior: $linha['entrega_pai_id'] !== null,
            vinculoEntregaSubordinada: (bool) $linha['vinculo_entrega_subordinada'],
            pontoFocalNome: $linha['ponto_focal_nome'],
            situacao: $situacao->value,
            situacaoLabel: $situacao->label(),
            situacaoComplementar: $this->situacaoPolicy->situacaoComplementar($situacao, $linha['data_inicio'], $linha['data_fim'], $hoje),
            acompanhamentoEspecial: $acompanhamentoEspecial,
            participantes: $participantes,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
