<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\CadeiaValor\Contracts\CadeiaValorReadRepositoryContract;
use App\Repository\Planejamento\Contracts\PlanejamentoReadRepositoryContract;
use App\Repository\PlanejamentoObjetivo\Contracts\PlanejamentoObjetivoReadRepositoryContract;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\PlanoEntregaEntregaVinculoRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\SincronizarVinculosDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\VinculoCadastradoDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\VinculoNavegacaoNodeDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\VinculoNavegacaoQueryDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Auth;

/**
 * #2495: orquestra a navegação, a listagem e a sincronização dos vínculos de uma
 * Entrega. Regras de negócio em alto nível; o acesso a dados é feito pelos
 * repositórios próprios de cada entidade (o repositório de vínculos cuida apenas
 * das suas tabelas de junção).
 */
class VinculoService
{
    public function __construct(
        private readonly PlanoEntregaEntregaVinculoRepository $vinculoRepository,
        private readonly PlanoEntregaEntregaRepository $entregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanejamentoReadRepositoryContract $planejamentoRepository,
        private readonly PlanejamentoObjetivoReadRepositoryContract $objetivoRepository,
        private readonly CadeiaValorReadRepositoryContract $cadeiaValorRepository,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly PlanoEntregaAuthorizationValidator $leituraAuthorizationValidator,
        private readonly PlanoEntregaEntregaAuthorizationValidator $gestaoAuthorizationValidator,
    ) {}

    /**
     * #2495 RN17/RN24-42: navegação progressiva da coluna "Incluir Vínculo".
     *
     * @return array<int, array<string, mixed>>
     */
    public function navegar(VinculoNavegacaoQueryDTO $query): array
    {
        $this->leituraAuthorizationValidator->autorizarLeitura($query->planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($query->planoEntregaId, $query->entregaId);

        // RN24/RN30/RN37/RN38: anexa ao DTO o período da entrega e a unidade do
        // Plano de Entregas (RN37/RN38 partem da unidade do plano, não do demandante);
        // os métodos privados de navegação recebem apenas o query DTO.
        $query = $query->withEntrega($entrega->data_inicio, $entrega->data_fim, $this->unidadeDoPlano($entrega));

        $nodes = match ($query->tipo) {
            TipoVinculo::PLANEJAMENTO => $this->navegarPlanejamento($query),
            TipoVinculo::CADEIA_VALOR => $this->navegarCadeiaValor($query),
            TipoVinculo::ENTREGA_SUPERIOR => $this->navegarEntregas($query, superior: true),
            TipoVinculo::ENTREGA_SUBORDINADA => $this->navegarEntregas($query, superior: false),
        };

        $jaVinculados = $this->idsJaVinculados($query->tipo, $entrega->id);

        return array_map(
            static fn (VinculoNavegacaoNodeDTO $node): array => (new VinculoNavegacaoNodeDTO(
                id: $node->id,
                nome: $node->nome,
                temFilhos: $node->temFilhos,
                selecionavel: $node->selecionavel,
                jaVinculado: $node->selecionavel && in_array($node->id, $jaVinculados, true),
            ))->toArray(),
            $nodes,
        );
    }

    /**
     * #2495 RN45-51: vínculos cadastrados, agrupados nas 4 seções, com encadeamento.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function vinculosCadastrados(string $planoEntregaId, string $entregaId): array
    {
        $this->leituraAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($planoEntregaId, $entregaId);

        return [
            TipoVinculo::PLANEJAMENTO->value => $this->secaoObjetivos($entrega->id),
            TipoVinculo::CADEIA_VALOR->value => $this->secaoProcessos($entrega->id),
            TipoVinculo::ENTREGA_SUPERIOR->value => $this->secaoEntregas($entrega, superior: true),
            TipoVinculo::ENTREGA_SUBORDINADA->value => $this->secaoEntregas($entrega, superior: false),
        ];
    }

    /**
     * #2495 RN10/RN11/RN20/RN56: sincroniza (diff) os vínculos de uma seção.
     *
     * @return array{incluidos: int, removidos: int}
     */
    public function sincronizar(SincronizarVinculosDTO $dto): array
    {
        $plano = $this->gestaoAuthorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($dto->planoEntregaId, $dto->entregaId);
        $this->gestaoAuthorizationValidator->autorizarCicloVida($plano, (string) Auth::id());

        $this->validarElementos($dto, $entrega);

        // A atomicidade do diff (N inclusões + remoções) é garantida pelo próprio
        // repositório de escrita, dono dessa operação de múltiplas queries.
        return match ($dto->tipo) {
            TipoVinculo::PLANEJAMENTO => $this->vinculoRepository->sincronizarObjetivos($entrega->id, $dto->elementoIds),
            TipoVinculo::CADEIA_VALOR => $this->vinculoRepository->sincronizarProcessos($entrega->id, $dto->elementoIds),
            TipoVinculo::ENTREGA_SUPERIOR,
            TipoVinculo::ENTREGA_SUBORDINADA => $this->vinculoRepository->sincronizarVinculosEntregas($entrega->id, $dto->elementoIds),
        };
    }

    private function carregarEntrega(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->entregaRepository->findByIdAndPlano($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $entrega;
    }

    /**
     * RN37/RN38: unidade à qual o Plano de Entregas da entrega pertence
     * (`planos_entregas.unidade_id`). A navegação de unidades superiores/
     * subordinadas parte desta unidade — não do demandante da entrega
     * (`planos_entregas_entregas.unidade_id`), que pode ser qualquer unidade.
     */
    private function unidadeDoPlano(PlanoEntregaEntrega $entrega): string
    {
        return (string) $entrega->planoEntrega->unidade_id;
    }

    /**
     * RN24/RN30: período informado na navegação como CarbonPeriod (data_fim pode
     * ser nulo, período aberto); null significa ausência de limite de período.
     */
    private function periodoDaQuery(VinculoNavegacaoQueryDTO $query): ?CarbonPeriod
    {
        if ($query->dataInicio === null) {
            return null;
        }

        $periodo = CarbonPeriod::create($query->dataInicio);

        if ($query->dataFim !== null) {
            $periodo = $periodo->setEndDate($query->dataFim);
        }

        return $periodo;
    }

    /** @return array<int, VinculoNavegacaoNodeDTO> */
    private function navegarPlanejamento(VinculoNavegacaoQueryDTO $query): array
    {
        if ($query->planejamentoId === null) {
            // RN24/RN28: Planejamentos são apenas ponto de partida (não selecionáveis).
            // RN24: apenas Planejamentos com pelo menos 1 dia em comum com o período
            // da Entrega.
            return array_map(
                static fn (array $p): VinculoNavegacaoNodeDTO => new VinculoNavegacaoNodeDTO(
                    id: $p['id'],
                    nome: $p['nome'],
                    temFilhos: true,
                    selecionavel: false,
                ),
                $this->planejamentoRepository->listarTodos($this->periodoDaQuery($query)),
            );
        }

        // RN25/RN26/RN29: itens do nível subsequente; qualquer item é selecionável.
        return array_map(
            static fn (array $o): VinculoNavegacaoNodeDTO => new VinculoNavegacaoNodeDTO(
                id: $o['id'],
                nome: $o['nome'],
                temFilhos: $o['tem_filhos'],
                selecionavel: true,
            ),
            $this->objetivoRepository->listarPorNivel($query->planejamentoId, $query->parentId),
        );
    }

    /** @return array<int, VinculoNavegacaoNodeDTO> */
    private function navegarCadeiaValor(VinculoNavegacaoQueryDTO $query): array
    {
        if ($query->parentId === null && $query->planejamentoId === null) {
            // RN30/RN34: Cadeias de Valor são apenas ponto de partida.
            // Reutiliza planejamento_id para carregar a cadeia selecionada no 2º nível.
            // RN30: apenas Cadeias com pelo menos 1 dia em comum com o período da Entrega.
            return array_map(
                static fn (array $c): VinculoNavegacaoNodeDTO => new VinculoNavegacaoNodeDTO(
                    id: $c['id'],
                    nome: $c['nome'],
                    temFilhos: true,
                    selecionavel: false,
                ),
                $this->cadeiaValorRepository->listarCadeias($this->periodoDaQuery($query)),
            );
        }

        // planejamento_id transporta o cadeia_valor_id selecionado (raiz da navegação).
        $cadeiaValorId = $query->planejamentoId ?? (string) $query->parentId;

        // RN31/RN32/RN35: processos do nível subsequente; qualquer item é selecionável.
        return array_map(
            static fn (array $p): VinculoNavegacaoNodeDTO => new VinculoNavegacaoNodeDTO(
                id: $p['id'],
                nome: $p['nome'],
                temFilhos: $p['tem_filhos'],
                selecionavel: true,
            ),
            $this->cadeiaValorRepository->listarProcessosPorNivel($cadeiaValorId, $query->parentId),
        );
    }

    /**
     * #2495 RN36-42: navegação Unidade → Plano de Entregas → Entrega.
     *
     * @return array<int, VinculoNavegacaoNodeDTO>
     */
    private function navegarEntregas(VinculoNavegacaoQueryDTO $query, bool $superior): array
    {
        if ($query->unidadeSelecionadaId === null) {
            // Nível 1: Unidades superiores/subordinadas com Plano de Entregas (RN37/RN38).
            $unidadeIds = $this->unidadesElegiveis($query->planoUnidadeId, $superior);

            return array_map(
                static fn (array $u): VinculoNavegacaoNodeDTO => new VinculoNavegacaoNodeDTO(
                    id: $u['id'],
                    nome: $u['nome'],
                    temFilhos: true,
                    selecionavel: false, // RN41: Unidade é apenas navegação.
                ),
                $this->unidadeRepository->listarComPlanoEntrega($unidadeIds),
            );
        }

        if ($query->planoEntregaSelecionadoId === null) {
            // Nível 2: Planos de Entregas "Em execução" da unidade (RN39).
            return array_map(
                static fn (array $p): VinculoNavegacaoNodeDTO => new VinculoNavegacaoNodeDTO(
                    id: $p['id'],
                    nome: $p['nome'],
                    temFilhos: true,
                    selecionavel: false, // RN41: Plano de Entregas é apenas navegação.
                ),
                $this->planoEntregaRepository->listarEmExecucaoDaUnidade($query->unidadeSelecionadaId),
            );
        }

        // Nível 3: Entregas do Plano (RN40/RN42: somente Entrega é selecionável).
        return array_map(
            static fn (array $e): VinculoNavegacaoNodeDTO => new VinculoNavegacaoNodeDTO(
                id: $e['id'],
                nome: $e['nome'],
                temFilhos: false,
                selecionavel: true,
            ),
            $this->entregaRepository->listarPorPlano($query->planoEntregaSelecionadoId),
        );
    }

    /**
     * RN37/RN38: ids das unidades superiores (exclui a própria) ou subordinadas
     * à unidade informada. Sem unidade de referência, nenhuma unidade é elegível
     * (defensivo: o VinculoService anexa a unidade da Entrega ao DTO antes de navegar).
     *
     * @return list<string>
     */
    private function unidadesElegiveis(?string $unidadeId, bool $superior): array
    {
        if ($unidadeId === null) {
            return [];
        }

        if ($superior) {
            $ascendentes = $this->unidadeRepository->linhaAscendente($unidadeId);

            return array_values(array_filter(
                $ascendentes,
                static fn (string $id): bool => $id !== $unidadeId,
            ));
        }

        return $this->unidadeRepository->getSubordinadasRecursivasIds([$unidadeId]);
    }

    /** @return list<string> */
    private function idsJaVinculados(TipoVinculo $tipo, string $entregaId): array
    {
        return match ($tipo) {
            TipoVinculo::PLANEJAMENTO => array_column($this->vinculoRepository->listarObjetivosVinculados($entregaId), 'planejamento_objetivo_id'),
            TipoVinculo::CADEIA_VALOR => array_column($this->vinculoRepository->listarProcessosVinculados($entregaId), 'cadeia_processo_id'),
            TipoVinculo::ENTREGA_SUPERIOR,
            TipoVinculo::ENTREGA_SUBORDINADA => array_column($this->vinculoRepository->listarVinculosEntregaVinculados($entregaId), 'entrega_vinculada_id'),
        };
    }

    /** @return array<int, array<string, mixed>> */
    private function secaoObjetivos(string $entregaId): array
    {
        $vinculados = $this->vinculoRepository->listarObjetivosVinculados($entregaId);
        $ids = array_column($vinculados, 'planejamento_objetivo_id');
        $dados = $this->objetivoRepository->dadosEncadeamento($ids);

        $itens = array_map(
            fn (array $v): VinculoCadastradoDTO => new VinculoCadastradoDTO(
                id: $v['id'],
                elementoId: $v['planejamento_objetivo_id'],
                tipo: TipoVinculo::PLANEJAMENTO,
                nome: $dados[$v['planejamento_objetivo_id']]['nome'] ?? '',
                cadeia: $dados[$v['planejamento_objetivo_id']]['cadeia'] ?? [],
            ),
            $vinculados,
        );

        return $this->ordenarEExportar($itens);
    }

    /** @return array<int, array<string, mixed>> */
    private function secaoProcessos(string $entregaId): array
    {
        $vinculados = $this->vinculoRepository->listarProcessosVinculados($entregaId);
        $ids = array_column($vinculados, 'cadeia_processo_id');
        $dados = $this->cadeiaValorRepository->dadosEncadeamentoProcessos($ids);

        $itens = array_map(
            fn (array $v): VinculoCadastradoDTO => new VinculoCadastradoDTO(
                id: $v['id'],
                elementoId: $v['cadeia_processo_id'],
                tipo: TipoVinculo::CADEIA_VALOR,
                nome: $dados[$v['cadeia_processo_id']]['nome'] ?? '',
                cadeia: $dados[$v['cadeia_processo_id']]['cadeia'] ?? [],
            ),
            $vinculados,
        );

        return $this->ordenarEExportar($itens);
    }

    /**
     * #2495 RN45/RN50: vínculos de entrega separados em superior/subordinada pela
     * hierarquia de unidades (direção derivada no momento da leitura).
     *
     * @return array<int, array<string, mixed>>
     */
    private function secaoEntregas(PlanoEntregaEntrega $entrega, bool $superior): array
    {
        $vinculados = $this->vinculoRepository->listarVinculosEntregaVinculados($entrega->id);

        if ($vinculados === []) {
            return [];
        }

        $ids = array_column($vinculados, 'entrega_vinculada_id');
        $dados = $this->entregaRepository->dadosEncadeamento($ids);
        $superioresIds = $this->unidadesElegiveis($this->unidadeDoPlano($entrega), superior: true);

        $tipo = $superior ? TipoVinculo::ENTREGA_SUPERIOR : TipoVinculo::ENTREGA_SUBORDINADA;

        $itens = [];
        foreach ($vinculados as $v) {
            $elementoId = $v['entrega_vinculada_id'];
            $dado = $dados[$elementoId] ?? null;

            if ($dado === null) {
                continue;
            }

            $ehSuperior = in_array($dado['unidade_id'], $superioresIds, true);

            if ($ehSuperior !== $superior) {
                continue;
            }

            $itens[] = new VinculoCadastradoDTO(
                id: $v['id'],
                elementoId: $elementoId,
                tipo: $tipo,
                nome: $dado['nome'],
                cadeia: $dado['cadeia'],
                etiqueta: $dado['etiqueta'],
            );
        }

        return $this->ordenarEExportar($itens);
    }

    /**
     * #2495 RN51: ordena alfabeticamente pelo nome e exporta para array.
     *
     * @param array<int, VinculoCadastradoDTO> $itens
     * @return array<int, array<string, mixed>>
     */
    private function ordenarEExportar(array $itens): array
    {
        usort($itens, static fn (VinculoCadastradoDTO $a, VinculoCadastradoDTO $b): int => strcasecmp($a->nome, $b->nome));

        return array_map(static fn (VinculoCadastradoDTO $dto): array => $dto->toArray(), $itens);
    }

    /**
     * #2495 RN21/RN28/RN34/RN42: valida que os elementos informados existem e são
     * elegíveis para o tipo de vínculo.
     */
    private function validarElementos(SincronizarVinculosDTO $dto, PlanoEntregaEntrega $entrega): void
    {
        if ($dto->elementoIds === []) {
            return;
        }

        if ($dto->tipo === TipoVinculo::PLANEJAMENTO) {
            $inexistentes = $this->objetivoRepository->idsInexistentes($dto->elementoIds);
            if ($inexistentes !== []) {
                throw new ValidateException('Há itens de Planejamento Institucional inválidos.');
            }

            return;
        }

        if ($dto->tipo === TipoVinculo::CADEIA_VALOR) {
            $inexistentes = $this->cadeiaValorRepository->processosInexistentes($dto->elementoIds);
            if ($inexistentes !== []) {
                throw new ValidateException('Há itens de Cadeia de Valor inválidos.');
            }

            return;
        }

        // ENTREGA_SUPERIOR / ENTREGA_SUBORDINADA: as entregas devem pertencer às
        // unidades superiores ou subordinadas da unidade do Plano de Entregas
        // (RN37/RN38/RN42 — não do demandante).
        $unidadeDoPlano = $this->unidadeDoPlano($entrega);
        $unidadesElegiveis = array_values(array_unique(array_merge(
            $this->unidadesElegiveis($unidadeDoPlano, superior: true),
            $this->unidadesElegiveis($unidadeDoPlano, superior: false),
        )));

        $foraDasUnidades = $this->entregaRepository->idsForaDasUnidades($dto->elementoIds, $unidadesElegiveis);

        if ($foraDasUnidades !== []) {
            throw new ValidateException('Há Entregas que não pertencem às unidades superiores ou subordinadas.');
        }
    }
}
