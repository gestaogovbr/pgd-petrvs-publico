<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Exceptions\NotFoundException;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\Repository\PlanoEntregaEntregaProgressoRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoLinhaDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoStoreDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoStoreValidator;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoUpdateValidator;
use App\V2\PlanoEntrega\Entrega\Support\MetaValorHelper;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Orquestra os Registros de Execução da Entrega (RN12-49):
 * autoriza (RN01-04) → valida (RN14-51) → persiste progresso → sincroniza a Entrega.
 */
class PlanoEntregaEntregaRegistroExecucaoService
{
    /** Tipo padrão das entregas criadas na v2 (planos legados v1 podem diferir). */
    private const TIPO_INDICADOR_PADRAO = 'QUANTIDADE';

    public function __construct(
        private readonly PlanoEntregaEntregaAuthorizationValidator $authorizationValidator,
        private readonly RegistroExecucaoStoreValidator $storeValidator,
        private readonly RegistroExecucaoUpdateValidator $updateValidator,
        private readonly RegistroExecucaoPolicy $policy,
        private readonly AlcanceMetaPolicy $alcanceMetaPolicy,
        private readonly PlanoEntregaEntregaRepository $entregaRepository,
        private readonly PlanoEntregaEntregaProgressoRepository $progressoRepository,
    ) {}

    /**
     * RN37-40: Histórico dos Registros de Execução (timeline, ordem decrescente por
     * data de referência). Leitura liberada a quem tem acesso à Entrega (RN04); as
     * flags de edição refletem a permissão de gestão (RN41-42).
     *
     * @return array<int, array<string, mixed>>
     */
    public function historico(string $planoEntregaId, string $entregaId): array
    {
        $this->authorizationValidator->validar($planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($planoEntregaId, $entregaId);

        $podeGerir = $this->authorizationValidator->podeGerirEntrega($entrega, (string) Auth::id());
        $tipoIndicador = $this->tipoIndicador($entrega);
        $registros = $this->progressoRepository->findByEntregaId($entregaId)->all();

        return array_map(
            fn (PlanoEntregaEntregaProgresso $registro) => $this->montarLinha($registro, $entrega, $registros, $podeGerir, $tipoIndicador)->toArray(),
            $registros,
        );
    }

    /** RN32: cria o Registro de Execução e sincroniza a Entrega. */
    public function store(RegistroExecucaoStoreDTO $dto): PlanoEntregaEntrega
    {
        $entrega = $this->carregarEntrega($dto->planoEntregaId, $dto->entregaId);
        $this->authorizationValidator->autorizarGestaoEntrega($entrega, (string) Auth::id());

        $tipoIndicador = $this->tipoIndicador($entrega);
        $registros = $this->progressoRepository->findByEntregaId($dto->entregaId)->all();
        $this->storeValidator->validar($dto, $entrega, $registros, $tipoIndicador);

        return DB::transaction(function () use ($dto, $entrega, $tipoIndicador) {
            $chave = MetaValorHelper::chaveValor($tipoIndicador);

            $this->progressoRepository->create([
                'plano_entrega_entrega_id' => $dto->entregaId,
                'usuario_id' => (string) Auth::id(),
                'data_progresso' => $dto->dataReferencia,
                'meta' => (array) ($entrega->meta ?? []),
                'realizado' => [$chave => $dto->valorAtingido],
                'registro_execucao' => $dto->detalhamento,
            ]);

            $this->sincronizarEntrega($entrega);

            return $entrega;
        });
    }

    /** RN43-47: edita Detalhamento (qualquer registro) e/ou Valor Atingido (último). */
    public function update(RegistroExecucaoUpdateDTO $dto): PlanoEntregaEntrega
    {
        $entrega = $this->carregarEntrega($dto->planoEntregaId, $dto->entregaId);
        $this->authorizationValidator->autorizarGestaoEntrega($entrega, (string) Auth::id());

        $registro = $this->progressoRepository->findByIdAndEntrega($dto->registroId, $dto->entregaId);
        if ($registro === null) {
            throw new NotFoundException('Registro de Execução não encontrado.');
        }

        $tipoIndicador = $this->tipoIndicador($entrega);
        $registros = $this->progressoRepository->findByEntregaId($dto->entregaId)->all();
        $this->updateValidator->validar($dto, $entrega, $registro, $registros, $tipoIndicador);

        return DB::transaction(function () use ($dto, $entrega, $registro, $tipoIndicador) {
            $chave = MetaValorHelper::chaveValor($tipoIndicador);
            $realizado = (array) ($registro->realizado ?? []);
            $realizado[$chave] = (float) ($dto->valorAtingido ?? 0);

            $this->progressoRepository->update($registro->id, [
                'realizado' => $realizado,
                'registro_execucao' => $dto->detalhamento,
            ]);

            $this->sincronizarEntrega($entrega);

            return $entrega;
        });
    }

    /**
     * RN08-09/RN35-36: o Valor Atingido e o Alcance da Meta da Entrega refletem o
     * Registro de Execução com a data de referência mais recente.
     */
    private function sincronizarEntrega(PlanoEntregaEntrega $entrega): void
    {
        $registros = $this->progressoRepository->findByEntregaId($entrega->id)->all();
        $maisRecente = $this->policy->registroMaisRecentePorReferencia($registros);

        $chave = MetaValorHelper::chaveValor($this->tipoIndicador($entrega));
        $realizado = $maisRecente !== null ? (array) ($maisRecente->realizado ?? []) : [$chave => 0];

        $this->entregaRepository->update($entrega->id, ['realizado' => $realizado]);
    }

    /**
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    private function montarLinha(
        PlanoEntregaEntregaProgresso $registro,
        PlanoEntregaEntrega $entrega,
        array $registros,
        bool $podeGerir,
        string $tipoIndicador,
    ): RegistroExecucaoLinhaDTO {
        $valor = MetaValorHelper::valorAbsoluto((array) ($registro->realizado ?? []), $tipoIndicador);
        $metaValor = MetaValorHelper::valorAbsoluto((array) ($entrega->meta ?? []), $tipoIndicador);

        $detalhamento = (string) ($registro->registro_execucao ?? '');

        $podeEditarValor = $podeGerir
            && $this->policy->permiteRegistro($entrega)
            && $this->policy->podeEditarValor($registro, $registros);

        $podeEditarDetalhamento = $podeGerir && $this->policy->permiteRegistro($entrega);

        return new RegistroExecucaoLinhaDTO(
            id: $registro->id,
            dataReferencia: substr((string) $registro->data_progresso, 0, 10),
            valorAtingido: $valor,
            percentualAlcance: $this->alcanceMetaPolicy->calcular($valor, $metaValor),
            detalhamento: $detalhamento,
            registradoEm: $registro->created_at !== null ? $registro->created_at->format('Y-m-d H:i:s') : null,
            responsavel: $registro->usuario?->nome,
            podeEditarValor: $podeEditarValor,
            podeEditarDetalhamento: $podeEditarDetalhamento,
        );
    }

    private function carregarEntrega(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->entregaRepository->findByIdAndPlanoComTipoIndicador($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $entrega;
    }

    /** tipo_indicador da Entrega (do catálogo); QUANTIDADE por padrão (entregas v2). */
    private function tipoIndicador(PlanoEntregaEntrega $entrega): string
    {
        return $entrega->entrega?->tipo_indicador ?? self::TIPO_INDICADOR_PADRAO;
    }
}
