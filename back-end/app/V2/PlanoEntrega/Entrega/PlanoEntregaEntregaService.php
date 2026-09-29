<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\EntregaRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaDetalheDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\HistoricoEntregaLinhaDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaStoreValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaUpdateValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanoEntregaEntregaService
{
    private const TIPO_INDICADOR_QUANTIDADE = 'QUANTIDADE';
    private const ENTREGA_CATALOGO_NOME = 'Meta Quantitativa';
    private const ENTREGA_CATALOGO_DESCRICAO = 'Meta quantitativa padrão para entregas do PGD';

    public function __construct(
        private readonly PlanoEntregaEntregaAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaEntregaStoreValidator $storeValidator,
        private readonly PlanoEntregaEntregaUpdateValidator $updateValidator,
        private readonly PlanoEntregaEntregaRepository $planoEntregaEntregaRepository,
        private readonly EntregaRepository $catalogoEntregaRepository,
        private readonly PlanoEntregaAuthorizationValidator $planoAuthorizationValidator,
        private readonly PlanoEntregaEntregaSituacaoPolicy $situacaoPolicy,
    ) {}

    public function store(PlanoEntregaEntregaStoreDTO $dto): PlanoEntregaEntrega
    {
        $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $this->storeValidator->validar($dto);

        return DB::transaction(function () use ($dto) {
            $data = $dto->toModelArray();
            $data['entrega_id'] = $this->resolverEntregaCatalogoId();

            // TODO: Lógica de "Iniciar Automaticamente" (RN19-21) — card de ciclo de vida

            $entrega = $this->planoEntregaEntregaRepository->create($data);

            // #2431 RN92: registra a Inclusão no histórico (responsável = usuário logado).
            StatusTemplate::incluida($entrega);

            return $entrega;
        });
    }

    public function update(PlanoEntregaEntregaUpdateDTO $dto): PlanoEntregaEntrega
    {
        $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($dto->entregaId, $dto->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $this->updateValidator->validar($dto, $entrega);

        return DB::transaction(function () use ($entrega, $dto) {
            // TODO: Lógica de "Iniciar Automaticamente" (RN19-21) — card de ciclo de vida

            $dados = $dto->toModelArray();

            // #2431 RN40: se a unidade responsável mudar e o Ponto Focal atual não for
            // mais elegível na nova unidade, a designação é removida (o Ponto Focal
            // acompanha a unidade responsável pela Entrega).
            if ($entrega->ponto_focal_id !== null && $dto->demandanteId !== $entrega->unidade_id) {
                if (!$this->planoEntregaEntregaRepository->isUsuarioElegivelPontoFocal($dto->demandanteId, $entrega->ponto_focal_id)) {
                    $dados['ponto_focal_id'] = null;
                }
            }

            $atualizada = $this->planoEntregaEntregaRepository->update($entrega->id, $dados);

            if ($atualizada === null) {
                throw new NotFoundException('Entrega não encontrada.');
            }

            return $atualizada;
        });
    }

    public function detalhe(string $planoEntregaId, string $entregaId): EntregaDetalheDTO
    {
        $this->planoAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());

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

        $podeGerir = $this->authorizationValidator->podeGerirEntrega($entrega, (string) Auth::id());

        return EntregaDetalheDTO::fromEntrega($entrega, $resumo, $participantes, $contribuicoes, $situacaoComplementar, $historico, $podeGerir);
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
     * @return array{items: array<int, array{id: string, nome: string}>, total: int}
     */
    public function elegiveisPontoFocal(ElegiveisPontoFocalQueryDTO $query): array
    {
        $this->planoAuthorizationValidator->autorizarLeitura($query->planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($query->entregaId, $query->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $this->planoEntregaEntregaRepository->usuariosElegiveisPontoFocal($entrega->unidade_id, $query);
    }

    /**
     * #2461 RN45/RN46: marca/desmarca (toggle) a Entrega para Acompanhamento
     * Especial do usuário logado. A marcação é individual — basta poder visualizar
     * o plano. Retorna o novo estado (true = marcada).
     */
    public function toggleAcompanhamentoEspecial(string $planoEntregaId, string $entregaId): bool
    {
        $this->planoAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $this->planoEntregaEntregaRepository->toggleAcompanhamentoEspecial((string) Auth::id(), $entregaId);
    }

    /**
     * #2431 RN39/RN40: define (ou remove) o Ponto Focal da entrega. O Ponto Focal
     * deve ser agente lotado, vinculado ou delegado da unidade responsável pela entrega.
     */
    public function definirPontoFocal(DefinirPontoFocalDTO $dto): PlanoEntregaEntrega
    {
        $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($dto->entregaId, $dto->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $this->validarPontoFocalElegivel($dto->pontoFocalId, $entrega->unidade_id);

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

    /**
     * Busca no catálogo de entregas um registro com tipo_indicador = QUANTIDADE.
     * Se não existir, cria um registro padrão.
     */
    private function resolverEntregaCatalogoId(): string
    {
        $entrega = $this->catalogoEntregaRepository->findFirstByTipoIndicador(self::TIPO_INDICADOR_QUANTIDADE);

        if ($entrega !== null) {
            return $entrega->id;
        }

        $nova = $this->catalogoEntregaRepository->create([
            'nome' => self::ENTREGA_CATALOGO_NOME,
            'descricao' => self::ENTREGA_CATALOGO_DESCRICAO,
            'tipo_indicador' => self::TIPO_INDICADOR_QUANTIDADE,
        ]);

        return $nova->id;
    }
}
