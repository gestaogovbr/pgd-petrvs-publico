<?php

namespace App\V2\PlanoEntrega;

use App\Models\PlanoEntrega;
use App\Exceptions\NotFoundException;
use App\Support\AuthenticatedUsuario;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\PlanoEntregaContribuicaoRepository;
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
use App\V2\PlanoEntrega\Validators\PlanoEntregaClonarValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaCloneDTO;
use App\Enums\EntregaSituacao;
use App\Enums\RepeticaoUnidade;
use App\Models\PlanoEntregaEntrega;
use App\V2\PlanoEntrega\Entrega\Support\ProximaRepeticaoCalculator;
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
        private readonly PlanoEntregaClonarValidator $clonarValidator,
        private readonly PlanoEntregaAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaEntregaSituacaoPolicy $situacaoPolicy,
        private readonly HistoricoPlanoDataProvider $historicoDataProvider,
        private readonly PlanoEntregaEntregaRepository $planoEntregaEntregaRepository,
        private readonly PlanoEntregaHomologacaoPolicy $homologacaoPolicy,
        private readonly PlanoEntregaContribuicaoRepository $contribuicaoRepository,
    ) {}

    public function store(array $data): PlanoEntrega
    {
        $dto = PlanoEntregaStoreDTO::fromArray($data, Auth::id());

        $this->storeValidator->validarAutorizacao($dto);
        $this->storeValidator->validar($dto);

        if (!$dto->isClone()) {
            return DB::transaction(function () use ($dto) {
                $plano = $this->planoEntregaRepository->create($dto->toArray());

                // #2461/#2498: toda transição de status do PE passa pelo StatusTemplate.
                StatusTemplate::incluido($plano);

                return $plano;
            });
        }

        return $this->clonar($dto);
    }

    /**
     * #2498 RN81-90: cria o novo PE a partir de um PE de origem, copiando as Entregas
     * (metas, repetição, etiquetas, vínculos, checklist resetado) e preservando a
     * hierarquia (entrega_pai_id remapeada). Datas e dados derivados de PT não são
     * copiados. O novo PE nasce em Rascunho (INCLUIDO) e a origem fica intacta.
     */
    private function clonar(PlanoEntregaStoreDTO $dto): PlanoEntrega
    {
        $planoOrigem = $this->clonarValidator->validar((string) $dto->cloneDe, (string) Auth::id());

        return DB::transaction(function () use ($dto, $planoOrigem) {
            $clone = $this->planoEntregaRepository->create($dto->toArray());

            // #2498 RN90-III: novo PE em Rascunho (INCLUIDO).
            StatusTemplate::incluido($clone);

            $this->clonarEntregas($planoOrigem->id, $clone, $dto->dataInicio);

            return $clone;
        });
    }

    /**
     * #2498 RN85/RN87: clona as Entregas do PE de origem para o novo PE, remapeando a
     * hierarquia (entrega_pai_id) dos ids antigos para os novos.
     */
    private function clonarEntregas(string $planoOrigemId, PlanoEntrega $clone, string $dataInicioPlano): void
    {
        $entregas = $this->planoEntregaEntregaRepository->findAllByPlanoComVinculos($planoOrigemId);
        $this->recriarEntregasComHierarquia($entregas, $clone, $dataInicioPlano);
    }

    /**
     * Processa as Entregas em ordem de hierarquia (pais antes dos filhos), criando cada
     * uma no novo PE e registrando o mapeamento id antigo -> novo para remapear
     * entrega_pai_id das filhas.
     *
     * @param Collection<int, PlanoEntregaEntrega> $entregas
     */
    private function recriarEntregasComHierarquia(Collection $entregas, PlanoEntrega $clone, string $dataInicioPlano): void
    {
        $dtos = $entregas->map(fn (PlanoEntregaEntrega $entrega) => PlanoEntregaEntregaCloneDTO::fromEntrega($entrega));
        $mapaIds = [];
        $pendentes = $dtos->all();

        while ($pendentes !== []) {
            $progrediu = false;

            foreach ($pendentes as $chave => $entregaDTO) {
                $paiOriginal = $entregaDTO->entregaPaiIdOriginal;

                if ($paiOriginal !== null && !array_key_exists($paiOriginal, $mapaIds)) {
                    continue;
                }

                $paiNovo = $paiOriginal !== null ? $mapaIds[$paiOriginal] : null;
                $nova = $this->planoEntregaEntregaRepository->createForPlano(
                    $clone->id,
                    $entregaDTO->toArray($dataInicioPlano, $paiNovo),
                );

                $this->planoEntregaEntregaRepository->createVinculos(
                    $nova->id,
                    $entregaDTO->objetivosIds,
                    $entregaDTO->processosIds,
                );

                if ($entregaDTO->entregaIdOriginal !== null) {
                    $mapaIds[$entregaDTO->entregaIdOriginal] = $nova->id;
                }

                unset($pendentes[$chave]);
                $progrediu = true;
            }

            if (!$progrediu) {
                // #2498: pai órfão (fora do plano) — cria as restantes como raiz.
                $pendentes = $this->criarPendentesComoRaiz($pendentes, $clone, $dataInicioPlano, $mapaIds);
            }
        }
    }

    /**
     * @param array<int|string, PlanoEntregaEntregaCloneDTO> $pendentes
     * @param array<string, string> $mapaIds
     * @return array<int|string, PlanoEntregaEntregaCloneDTO>
     */
    private function criarPendentesComoRaiz(array $pendentes, PlanoEntrega $clone, string $dataInicioPlano, array &$mapaIds): array
    {
        foreach ($pendentes as $entregaDTO) {
            $nova = $this->planoEntregaEntregaRepository->createForPlano(
                $clone->id,
                $entregaDTO->toArray($dataInicioPlano, null),
            );

            $this->planoEntregaEntregaRepository->createVinculos(
                $nova->id,
                $entregaDTO->objetivosIds,
                $entregaDTO->processosIds,
            );

            if ($entregaDTO->entregaIdOriginal !== null) {
                $mapaIds[$entregaDTO->entregaIdOriginal] = $nova->id;
            }
        }

        return [];
    }

    /**
     * @return array{plano: PlanoEntrega, indicadores: array<string, mixed>, avaliacao: ?array<string, mixed>, permissoes: array{pode_gerir: bool, pode_tramitar: bool, pode_homologar_avaliar: bool, pode_cancelar_avaliacao: bool, pode_definir_contribuicoes: bool}, dispensado_homologacao: bool}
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
            'permissoes' => $this->permissoes($plano, $usuarioId),
            // #2498 RN34/RN35: informa ao front se o envio dispensa homologação (vai direto para execução),
            // para que a confirmação exiba a mensagem específica da RN35.
            'dispensado_homologacao' => $this->homologacaoPolicy->isDispensadoDeHomologacao($plano->unidade_id),
        ];
    }

    /**
     * Dados da v1 não tratados pelas telas v2 (Planejamento Institucional, Cadeia de Valor,
     * plano superior e criador). Disponível somente para planos criados na v1.
     *
     * @return array<string, mixed>
     */
    public function legado(string $id): array
    {
        $plano = $this->authorizationValidator->autorizarLeitura($id, (string) Auth::id());

        if (!$plano->isCriadoNaV1()) {
            throw new NotFoundException('O Plano de Entregas não possui dados legados.');
        }

        return $this->planoEntregaRepository->buscarDadosLegado($plano->id)->toArray();
    }

    /**
     * @return array{pode_gerir: bool, pode_tramitar: bool, pode_homologar_avaliar: bool, pode_cancelar_avaliacao: bool, pode_definir_contribuicoes: bool}
     */
    private function permissoes(PlanoEntrega $plano, string $usuarioId): array
    {
        $podeGerir = $this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioId, true);

        return [
            'pode_gerir' => $podeGerir,
            // RN29/37/47/52: enviar/cancelar homologação e avaliação exigem chefia titular/substituta (sem delegado).
            'pode_tramitar' => $podeGerir
                && $this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioId, false),
            'pode_homologar_avaliar' => $this->unidadeRepository->isUsuarioChefiaEmUnidadeSuperior($plano->unidade_id, $usuarioId),
            // #2498 RN63: cancelar avaliação é exclusivo do Administrador Master (capacidade MOD_PENT_CANC_AVAL).
            'pode_cancelar_avaliacao' => AuthenticatedUsuario::logged()?->hasPermissionTo('MOD_PENT_CANC_AVAL') ?? false,
            // RN25: definir contribuições — chefia recursiva OU participante da unidade
            // do PE (mesma lista apresentada nas colunas da matriz, RN05).
            'pode_definir_contribuicoes' => $podeGerir
                || $this->ehParticipanteDaUnidade($plano->unidade_id, $usuarioId),
        ];
    }

    /**
     * RN05/RN25: o participante é quem aparece nas colunas da matriz
     * (participantesDaUnidade) — mesma definição validada pelo StoreValidator.
     */
    private function ehParticipanteDaUnidade(string $unidadeId, string $usuarioId): bool
    {
        foreach ($this->contribuicaoRepository->participantesDaUnidade($unidadeId) as $participante) {
            if ($participante['id'] === $usuarioId) {
                return true;
            }
        }

        return false;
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
     * @deprecated Bloco Histórico removido da Tela Específica do PE v2 (endpoint removido
     *             em routes/api_tenant/v2/plano-entrega.php). Sem consumidor no front-end;
     *             mantido temporariamente para eventual reuso.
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

        // #2288 RN-id: com ID (numero) informado, a busca desconsidera os demais
        // filtros da tela (período, vigentes, arquivados, nome, status,
        // subordinadas e a unidade explícita), preservando apenas o escopo de
        // permissões do usuário (unidadesId restrito pelo indexValidator).
        if ($filtro->numero !== null) {
            $filtro = $filtro->somentePorNumero();
        } elseif ($filtro->subordinadas && $filtro->unidadesId) {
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
     * contrato de listagem (planos_trabalho_count, esforco_planejado, esforco_realizado
     * e participantes da própria unidade / de outras unidades).
     * O esforço usa a MESMA fórmula canônica do show ({@see EsforcoPlanoTrabalhoSqlSupport}),
     * arredondada em 1 casa como em buscarIndicadores. Reutilizável pelos endpoints de
     * pendência para que retornem o MESMO contrato da listagem (PlanoEntregaListItem).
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
        $esforcosMap = $this->planoEntregaRepository->esforcosPorPlanosEntrega($ids);
        $participantesMap = $this->planoEntregaRepository->participantesPorPlanosEntrega($ids);

        foreach ($result->items() as $plano) {
            $plano->planos_trabalho_count = $planosTrabalhoMap[$plano->id] ?? 0;
            // Planos sem PT vinculado recebem 0.0 (não aparecem no mapa).
            $esforcos = $esforcosMap[$plano->id] ?? null;
            $plano->esforco_planejado = round($esforcos?->planejado ?? 0.0, 1);
            $plano->esforco_realizado = round($esforcos?->realizado ?? 0.0, 1);

            $participantes = $participantesMap[$plano->id] ?? [];
            $plano->participantes_da_unidade = $participantes['da_unidade'] ?? 0;
            $plano->participantes_de_outras_unidades = $participantes['de_outras_unidades'] ?? 0;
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
    public function buscarEntregasPorPlano(PlanoEntregaEntregaBuscaDTO $dto): array
    {
        $linhas = $this->planoEntregaRepository->resumoEntregasPorPlano($dto->planoEntregaId);
        $participantesPorEntrega = $this->planoEntregaRepository->participantesPorPlano($dto->planoEntregaId);
        $hoje = now();

        return array_map(function (array $linha) use ($participantesPorEntrega, $hoje) {
            return $this->montarLinhaResumo($linha, $participantesPorEntrega[$linha['id']] ?? [], $hoje)->toArray();
        }, $linhas);
    }

    /**
     * @param array<string, mixed> $linha
     * @param array<int, array{nome: string}> $participantes
     */
    private function montarLinhaResumo(array $linha, array $participantes, \Carbon\CarbonInterface $hoje): EntregaLinhaResumoDTO
    {
        $meta = $this->decodeJson($linha['meta']);
        $realizado = $this->decodeJson($linha['realizado']);
        $progressoInicioJson = $this->decodeJson($linha['progresso_inicio'] ?? null);

        $tipoIndicador = ($linha['tipo_indicador'] ?? null) === 'PORCENTAGEM' ? 'PORCENTAGEM' : 'QUANTIDADE';
        $chave = $tipoIndicador === 'PORCENTAGEM' ? 'porcentagem' : 'quantitativo';

        $metaValor = (float) ($meta[$chave] ?? $meta['quantitativo'] ?? $meta['porcentagem'] ?? 0);
        $valorAtingido = (float) ($realizado[$chave] ?? $realizado['quantitativo'] ?? $realizado['porcentagem'] ?? 0);
        $progressoInicio = (float) ($progressoInicioJson[$chave] ?? $progressoInicioJson['quantitativo'] ?? $progressoInicioJson['porcentagem'] ?? 0);

        $situacao = EntregaSituacao::from($linha['situacao']);

        // #2461 RN52/RN53: próxima repetição (qualquer situação); null = última repetição.
        $repeticaoAtiva = (bool) ($linha['repeticao_ativa'] ?? false);
        $proximaRepeticao = null;

        if ($repeticaoAtiva) {
            $proximaRepeticao = ProximaRepeticaoCalculator::calcular(
                dataInicio: $linha['data_inicio'] ?? null,
                dataFim: $linha['data_fim'] ?? null,
                repeticaoValor: isset($linha['repeticao_valor']) ? (int) $linha['repeticao_valor'] : null,
                repeticaoUnidade: RepeticaoUnidade::tryFrom((string) ($linha['repeticao_unidade'] ?? '')),
                hoje: $hoje,
            );
        }

        return new EntregaLinhaResumoDTO(
            id: $linha['id'],
            nome: $linha['descricao'] ?? '',
            descricao: $linha['descricao_entrega'] ?? '',
            dataInicio: $linha['data_inicio'],
            dataFim: $linha['data_fim'],
            tipoMeta: $tipoIndicador,
            metaValor: $metaValor,
            progressoInicio: $progressoInicio,
            valorAtingido: $valorAtingido,
            esforcoPlanejado: round((float) $linha['esforco_planejado'], 1),
            esforcoRealizado: round((float) $linha['esforco_realizado'], 1),
            repeticaoAtiva: $repeticaoAtiva,
            vinculoPlanejamento: (bool) $linha['vinculo_planejamento'],
            vinculoCadeiaValor: (bool) $linha['vinculo_cadeia_valor'],
            vinculoEntregaSuperior: $linha['entrega_pai_id'] !== null,
            vinculoEntregaSubordinada: (bool) $linha['vinculo_entrega_subordinada'],
            pontoFocalNome: $linha['ponto_focal_nome'],
            situacao: $situacao->value,
            situacaoLabel: $situacao->label(),
            situacaoComplementar: $this->situacaoPolicy->situacaoComplementar($situacao, $linha['data_inicio'], $linha['data_fim'], $hoje),
            participantes: $participantes,
            etiquetas: $this->decodeJson($linha['etiquetas'] ?? null),
            proximaRepeticao: $proximaRepeticao?->format('Y-m-d'),
            ultimaRepeticao: $repeticaoAtiva && $proximaRepeticao === null,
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
