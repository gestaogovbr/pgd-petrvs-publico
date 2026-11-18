<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Enums\EntregaSituacao;
use App\Enums\TipoMeta;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\EntregaRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaRegistrar;
use App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaDetalheDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaLegadoDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\HistoricoEntregaLinhaDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\RegistroExecucaoIndividualLinhaDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\RegistrosExecucaoIndividuaisQueryDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaStoreValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaUpdateValidator;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanoEntregaEntregaService
{
    /** @var array<string, array{nome: string, descricao: string}> Catálogo padrão por tipo de meta. */
    private const CATALOGO_POR_TIPO = [
        'QUANTIDADE' => [
            'nome' => 'Meta Quantitativa',
            'descricao' => 'Meta quantitativa padrão para entregas do PGD',
        ],
        'PORCENTAGEM' => [
            'nome' => 'Meta Percentual',
            'descricao' => 'Meta percentual padrão para entregas do PGD',
        ],
    ];

    public function __construct(
        private readonly PlanoEntregaEntregaAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaEntregaStoreValidator $storeValidator,
        private readonly PlanoEntregaEntregaUpdateValidator $updateValidator,
        private readonly PlanoEntregaEntregaRepository $planoEntregaEntregaRepository,
        private readonly EntregaRepository $catalogoEntregaRepository,
        private readonly PlanoEntregaAuthorizationValidator $planoAuthorizationValidator,
        private readonly PlanoEntregaEntregaSituacaoPolicy $situacaoPolicy,
        private readonly PlanoEntregaStatusPolicy $statusPolicy,
        private readonly PlanoEntregaCienciaRegistrar $cienciaRegistrar,
    ) {}

    public function store(PlanoEntregaEntregaStoreDTO $dto): PlanoEntregaEntrega
    {
        $plano = $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $this->authorizationValidator->autorizarCicloVida($plano, (string) Auth::id());
        $this->storeValidator->validar($dto);

        return DB::transaction(function () use ($dto, $plano) {
            $data = $dto->toModelArray();
            $data['entrega_id'] = $this->resolverEntregaCatalogoId($dto->tipoMeta);

            $entrega = $this->planoEntregaEntregaRepository->create($data);

            // #2431 RN92: registra a Inclusão no histórico (responsável = usuário logado).
            StatusTemplate::incluida($entrega);

            // RN19/RN20: com o toggle habilitado, se a data prevista de início já ocorreu
            // (e o plano está Em execução), a Entrega é iniciada imediatamente após a criação.
            $this->aplicarInicioAutomaticoImediato($dto->iniciarAutomaticamente, $entrega, $plano);

            // #2461 RN28-RN31: inclusão de Entrega em plano Em Execução gera ciência
            // para a chefia da unidade imediatamente superior.
            if ($this->planoEmExecucao($plano)) {
                $this->cienciaRegistrar->registrarInclusaoEntrega($plano, $entrega);
            }

            return $entrega;
        });
    }

    public function update(PlanoEntregaEntregaUpdateDTO $dto): PlanoEntregaEntrega
    {
        $plano = $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $this->authorizationValidator->autorizarCicloVida($plano, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($dto->entregaId, $dto->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $this->updateValidator->validar($dto, $entrega);

        // #2461 RN28-RN31: avalia a alteração dos campos de meta ANTES de aplicar o
        // update, para decidir se a chefia superior deve ser notificada.
        $metaAlterada = $this->metaFoiAlterada($entrega, $dto);

        return DB::transaction(function () use ($entrega, $dto, $plano, $metaAlterada) {
            $dados = $dto->toModelArray();
            $dados['entrega_id'] = $this->resolverEntregaCatalogoId($dto->tipoMeta);

            // #2431 RN40: o seletor de Ponto Focal referencia a unidade responsável
            // pela Entrega (a unidade à qual o plano está ligado). Se o Ponto Focal
            // atual não for mais elegível nessa unidade, a designação é removida.
            if ($entrega->ponto_focal_id !== null
                && !$this->planoEntregaEntregaRepository->isUsuarioElegivelPontoFocal($plano->unidade_id, $entrega->ponto_focal_id)) {
                $dados['ponto_focal_id'] = null;
            }

            $atualizada = $this->planoEntregaEntregaRepository->update($entrega->id, $dados);

            if ($atualizada === null) {
                throw new NotFoundException('Entrega não encontrada.');
            }

            // RN36/RN37.B: se o toggle Iniciar Automaticamente for habilitado durante a
            // edição de uma Entrega ainda não iniciada e a data prevista de início já
            // tiver ocorrido, inicia imediatamente após o salvamento. Entregas já
            // iniciadas não são afetadas (o guard de situação Incluída garante RN37.B).
            $this->aplicarInicioAutomaticoImediato($dto->iniciarAutomaticamente, $atualizada, $plano);

            // #2461 RN28-RN31: alteração dos campos de meta (Tipo da Meta, Meta,
            // Progresso ao início e Descrição da Meta) em plano Em Execução gera ciência
            // para a chefia da unidade imediatamente superior.
            if ($metaAlterada && $this->planoEmExecucao($plano)) {
                $this->cienciaRegistrar->registrarAlteracaoMetaEntrega($plano, $atualizada);
            }

            return $atualizada;
        });
    }

    public function detalhe(string $planoEntregaId, string $entregaId): EntregaDetalheDTO
    {
        $plano = $this->planoAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdComRelacoes($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $resumo = $this->planoEntregaEntregaRepository->resumoEscalarEntrega($entrega->id);
        $participantes = $this->planoEntregaEntregaRepository->participantesDaEntrega($entrega->id);
        $contribuicoes = $this->planoEntregaEntregaRepository->contribuicoesIndividuais($entrega->id);

        $situacaoComplementar = $this->situacaoPolicy->situacaoComplementar(
            $entrega->situacao,
            $entrega->data_inicio,
            $entrega->data_fim,
            now(),
        );

        $historico = $this->montarHistorico($entrega);

        $podeGerir = $this->authorizationValidator->autorizarCicloVidaBool($plano, (string) Auth::id());

        // RN01-04: a gestão dos Registros de Execução também contempla o Ponto Focal,
        // por isso é exposta separadamente do ciclo de vida (pode_gerir).
        $podeGerirRegistroExecucao = $this->authorizationValidator->podeGerirRegistroExecucao(
            $plano,
            $entrega,
            (string) Auth::id(),
        );

        return EntregaDetalheDTO::fromEntrega(
            $entrega,
            $resumo,
            $participantes,
            $contribuicoes,
            $situacaoComplementar,
            $historico,
            $podeGerir,
            $podeGerirRegistroExecucao,
        );
    }

    /**
     * Dados da v1 não tratados pelas telas v2 para a Entrega. Disponível somente para
     * entregas de planos criados na v1.
     */
    public function legado(string $planoEntregaId, string $entregaId): EntregaLegadoDTO
    {
        $plano = $this->planoAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());

        if (!$plano->isCriadoNaV1()) {
            throw new NotFoundException('A Entrega não possui dados legados.');
        }

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $this->planoEntregaEntregaRepository->buscarDadosLegado($entrega->id);
    }

    /**
     * #2676 RN01-RN17: dados da modal Consolidação dos Registros de Execução
     * Individuais — os registros (contribuições de execução registradas) vinculados
     * à entrega, aplicando os filtros de período do PT e participante, além da
     * lista de participantes para o filtro e a identificação da entrega (cabeçalho).
     *
     * @return array{entrega: array{id: string, numero: int, nome: string}, registros: array<int, array<string, mixed>>, participantes: array<int, array{usuario_id: string, nome: string}>}
     */
    public function registrosExecucaoIndividuais(RegistrosExecucaoIndividuaisQueryDTO $query): array
    {
        $this->planoAuthorizationValidator->autorizarLeitura($query->planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdComRelacoes($query->entregaId, $query->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $registros = array_map(
            fn (array $row) => RegistroExecucaoIndividualLinhaDTO::fromArray($row)->toArray(),
            $this->planoEntregaEntregaRepository->registrosExecucaoIndividuais(
                $entrega->id,
                $query->participanteId,
                $query->periodoInicio,
                $query->periodoFim,
            ),
        );

        $participantes = $this->planoEntregaEntregaRepository->participantesComRegistroIndividual($entrega->id);

        return [
            'entrega' => [
                'id' => $entrega->id,
                'numero' => (int) $entrega->numero,
                'nome' => $entrega->descricao ?? '',
            ],
            'registros' => $registros,
            'participantes' => $participantes,
        ];
    }

    /**
     * #2431 RN90-95: monta o histórico da entrega a partir das transições de situação
     * registradas (a Inclusão é registrada no store via StatusTemplate), em ordem
     * cronológica.
     *
     * @return array<int, array<string, mixed>>
     */
    private function montarHistorico(PlanoEntregaEntrega $entrega): array
    {
        return array_map(
            fn (array $row) => HistoricoEntregaLinhaDTO::fromStatus($row)->toArray(),
            $this->planoEntregaEntregaRepository->historicoEntrega($entrega->id),
        );
    }

    /**
     * #2431 RN40: lista de agentes elegíveis a Ponto Focal da entrega (lotados,
     * vinculados ou delegados da unidade responsável pela entrega).
     *
     * @return array<int, array{id: string, nome: string}>
     */
    /**
     * @return LengthAwarePaginator<object{id: string, nome: string}>
     */
    public function elegiveisPontoFocal(ElegiveisPontoFocalQueryDTO $query): LengthAwarePaginator
    {
        $plano = $this->planoAuthorizationValidator->autorizarLeitura($query->planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($query->entregaId, $query->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        // #2431 RN40: os elegíveis a Ponto Focal são referenciados pela unidade
        // responsável pela entrega (unidade à qual o plano está ligado), não
        // pela unidade demandante da entrega (`$entrega->unidade_id`).
        return $this->planoEntregaEntregaRepository->usuariosElegiveisPontoFocal($plano->unidade_id, $query);
    }

    /**
     * #2431 RN39/RN40: define (ou remove) o Ponto Focal da entrega. O Ponto Focal
     * deve ser agente lotado, vinculado ou delegado da unidade responsável pela entrega.
     */
    public function definirPontoFocal(DefinirPontoFocalDTO $dto): PlanoEntregaEntrega
    {
        $plano = $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $this->authorizationValidator->autorizarCicloVida($plano, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($dto->entregaId, $dto->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $this->validarPontoFocalElegivel($dto->pontoFocalId, $plano->unidade_id);

        $atualizada = $this->planoEntregaEntregaRepository->update($entrega->id, ['ponto_focal_id' => $dto->pontoFocalId]);

        if ($atualizada === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $atualizada;
    }

    private function validarPontoFocalElegivel(?string $pontoFocalId, string $unidadeId): void
    {
        if ($pontoFocalId === null) {
            return;
        }

        if (!$this->planoEntregaEntregaRepository->isUsuarioElegivelPontoFocal($unidadeId, $pontoFocalId)) {
            throw new ValidateException('O Ponto Focal deve estar lotado, vinculado ou ser delegado da unidade responsável pela Entrega.');
        }
    }

    /** #2461: a ciência da chefia superior só se aplica a planos Em Execução (ATIVO). */
    private function planoEmExecucao(PlanoEntrega $plano): bool
    {
        return $this->statusPolicy->isEmExecucao((string) $plano->status);
    }

    /**
     * RN19/RN20/RN36: dispara o início imediato da Entrega quando o toggle Iniciar
     * Automaticamente está habilitado, a Entrega ainda está Incluída (RN37.B), a data
     * prevista de início já ocorreu e o Plano de Entregas está Em execução. Caso a data
     * prevista seja futura, nada ocorre aqui — o início será feito pelo disparo agendado
     * (RN19/RN37) na data prevista. Usa o fluxo normal de transição (com histórico),
     * pois há usuário autenticado no contexto da requisição.
     */
    private function aplicarInicioAutomaticoImediato(bool $iniciarAutomaticamente, PlanoEntregaEntrega $entrega, PlanoEntrega $plano): void
    {
        if (!$iniciarAutomaticamente) {
            return;
        }

        if (!$this->planoEmExecucao($plano)) {
            return;
        }

        if ($entrega->situacao !== EntregaSituacao::INCLUIDA) {
            return;
        }

        if ($entrega->data_inicio === null) {
            return;
        }

        $dataPrevista = Carbon::parse($entrega->data_inicio)->startOfDay();

        if ($dataPrevista->greaterThan(Carbon::now()->startOfDay())) {
            return;
        }

        StatusTemplate::iniciada($entrega);
    }

    /**
     * #2461 RN28-RN31: indica se algum campo de meta foi alterado em relação ao estado
     * atual da Entrega. Campos considerados: Tipo da Meta, Meta, Progresso ao início
     * deste plano e Descrição da Meta.
     */
    private function metaFoiAlterada(PlanoEntregaEntrega $entrega, PlanoEntregaEntregaUpdateDTO $dto): bool
    {
        $chaveAtual = $this->chaveMetaAtual($entrega);
        $chaveNova = $dto->tipoMeta->chaveValor();

        if ($chaveAtual !== $chaveNova) {
            return true;
        }

        if ($this->valorMeta($entrega->meta, $chaveAtual) !== $dto->metaValor) {
            return true;
        }

        if ($this->valorMeta($entrega->progresso_inicio, $chaveAtual) !== $dto->progressoInicio) {
            return true;
        }

        return (string) ($entrega->descricao_meta ?? '') !== $dto->descricaoMeta;
    }

    /** Sub-chave do JSON de meta atualmente armazenada (quantitativo/porcentagem). */
    private function chaveMetaAtual(PlanoEntregaEntrega $entrega): string
    {
        $meta = $this->jsonParaArray($entrega->meta);

        return array_key_exists('porcentagem', $meta) ? 'porcentagem' : 'quantitativo';
    }

    /** Extrai o valor numérico de um JSON de meta/progresso pela sub-chave informada. */
    private function valorMeta(mixed $json, string $chave): float
    {
        $dados = $this->jsonParaArray($json);

        return (float) ($dados[$chave] ?? 0);
    }

    /**
     * Normaliza o valor de uma coluna JSON (meta/progresso) para array associativo.
     * O cast AsJson devolve stdClass (json_decode sem associative), então convertemos.
     *
     * @return array<string, mixed>
     */
    private function jsonParaArray(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }

        if (is_object($json)) {
            return (array) $json;
        }

        if (is_string($json) && $json !== '') {
            $decoded = json_decode($json, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * Busca no catálogo de entregas um registro cujo tipo_indicador corresponda ao
     * tipo de meta selecionado (QUANTIDADE ou PORCENTAGEM). Se não existir, cria um
     * registro padrão para aquele tipo.
     */
    private function resolverEntregaCatalogoId(TipoMeta $tipoMeta): string
    {
        $tipoIndicador = $tipoMeta->value;

        $entrega = $this->catalogoEntregaRepository->findFirstByTipoIndicador($tipoIndicador);

        if ($entrega !== null) {
            return $entrega->id;
        }

        $padrao = self::CATALOGO_POR_TIPO[$tipoIndicador];

        $nova = $this->catalogoEntregaRepository->create([
            'nome' => $padrao['nome'],
            'descricao' => $padrao['descricao'],
            'tipo_indicador' => $tipoIndicador,
        ]);

        return $nova->id;
    }
}
