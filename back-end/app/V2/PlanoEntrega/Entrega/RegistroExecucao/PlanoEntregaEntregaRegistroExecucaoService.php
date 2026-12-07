<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Enums\TipoMeta;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Repository\PlanoEntregaEntregaRegistroExecucaoRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoLinhaDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoStoreDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\CalculadoraRegistrosExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\OperacaoRegistroExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegistroExecucaoDominio;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoValidator;
use App\V2\PlanoEntrega\Entrega\Support\MetaValorHelper;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Orquestra os Registros de Execução da Entrega: valida, recalcula a cadeia e sincroniza o realizado da Entrega.
 */
class PlanoEntregaEntregaRegistroExecucaoService
{
    public function __construct(
        private readonly PlanoEntregaEntregaAuthorizationValidator $authorizationValidator,
        private readonly RegistroExecucaoStatusPolicy $statusPolicy,
        private readonly PlanoEntregaEntregaRepository $entregaRepository,
        private readonly PlanoEntregaEntregaRegistroExecucaoRepository $registroRepository,
        private readonly CalculadoraRegistrosExecucao $calculadora,
        private readonly RegistroExecucaoValidator $validator,
    ) {}

    /**
     * Leitura liberada a quem tem acesso à Entrega; editar/excluir exige gestão e status vigentes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function historico(string $planoEntregaId, string $entregaId): array
    {
        $plano = $this->authorizationValidator->validar($planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($planoEntregaId, $entregaId);

        $podeGerir = $this->authorizationValidator->podeGerirRegistroExecucao($plano, $entrega, (string) Auth::id())
            && $this->statusPolicy->permiteRegistro($plano, $entrega);

        return array_map(
            fn (PlanoEntregaEntregaRegistroExecucao $registro) => $this->montarLinha($registro, $podeGerir)->toArray(),
            $this->registroRepository->findByEntregaId($entregaId)->all(),
        );
    }

    public function store(RegistroExecucaoStoreDTO $dto): PlanoEntregaEntrega
    {
        $entrega = $this->autorizar($dto->planoEntregaId, $dto->entregaId, OperacaoRegistroExecucao::INCLUIR);

        $registroNovo = new RegistroExecucaoDominio(
            id: null,
            periodoInicio: $dto->periodoInicio,
            periodoFim: $dto->periodoFim,
            realizadoInformado: $dto->realizadoPeriodo,
            acumuladoInformado: $dto->acumulado,
            detalhamento: $dto->detalhamento,
        );

        return DB::transaction(function () use ($entrega, $registroNovo) {
            // O lock na Entrega serializa escritas concorrentes; a cadeia é relida e
            // revalidada sob o lock para impedir sobreposição em inclusões simultâneas.
            $this->entregaRepository->findByIdForUpdate($entrega->id);

            $this->validator->validarRegistro(
                $registroNovo,
                $this->dominiosDaEntrega($entrega->id),
                $this->formatarData($entrega->data_inicio),
                $this->dataFimEntrega($entrega),
                $this->tipoMeta($entrega),
            );

            $recalculados = $this->calculadora->recalcular([...$this->dominiosDaEntrega($entrega->id), $registroNovo]);
            $recorte = $this->calculadora->recorteDe($recalculados, null);

            $this->registroRepository->create([
                'plano_entrega_entrega_id' => $entrega->id,
                'usuario_id' => (string) Auth::id(),
                'periodo_inicio' => $registroNovo->periodoInicio,
                'periodo_fim' => $registroNovo->periodoFim,
                'realizado_periodo' => $recorte['realizado_periodo'],
                'acumulado' => $recorte['acumulado'],
                'detalhamento' => $registroNovo->detalhamento,
            ]);

            $this->persistirCadeia($entrega, $recalculados);

            return $entrega;
        });
    }

    /** Só o registro editado é revalidado; os posteriores são apenas recalculados. */
    public function update(RegistroExecucaoUpdateDTO $dto): PlanoEntregaEntrega
    {
        $entrega = $this->autorizar($dto->planoEntregaId, $dto->entregaId, OperacaoRegistroExecucao::EDITAR);
        $registro = $this->carregarRegistro($dto->registroId, $dto->entregaId);

        $registroEditado = new RegistroExecucaoDominio(
            id: $registro->id,
            periodoInicio: $dto->periodoInicio,
            periodoFim: $dto->periodoFim,
            realizadoInformado: $dto->realizadoPeriodo,
            acumuladoInformado: $dto->acumulado,
            detalhamento: $dto->detalhamento,
        );

        return DB::transaction(function () use ($entrega, $registroEditado) {
            // Revalidação sob o lock: impede sobreposição em edições simultâneas.
            $this->entregaRepository->findByIdForUpdate($entrega->id);

            $this->validator->validarRegistro(
                $registroEditado,
                $this->dominiosDaEntrega($entrega->id),
                $this->formatarData($entrega->data_inicio),
                $this->dataFimEntrega($entrega),
                $this->tipoMeta($entrega),
            );

            $dominios = array_map(
                fn (RegistroExecucaoDominio $dominio) => $dominio->id === $registroEditado->id ? $registroEditado : $dominio,
                $this->dominiosDaEntrega($entrega->id),
            );

            $recalculados = $this->calculadora->recalcular($dominios);
            $recorte = $this->calculadora->recorteDe($recalculados, $registroEditado->id);

            $this->registroRepository->update((string) $registroEditado->id, [
                'periodo_inicio' => $registroEditado->periodoInicio,
                'periodo_fim' => $registroEditado->periodoFim,
                'realizado_periodo' => $recorte['realizado_periodo'],
                'acumulado' => $recorte['acumulado'],
                'detalhamento' => $registroEditado->detalhamento,
            ]);

            $this->persistirCadeia($entrega, $recalculados, $registroEditado->id);

            return $entrega;
        });
    }

    /** Soft delete. */
    public function delete(string $planoEntregaId, string $entregaId, string $registroId): PlanoEntregaEntrega
    {
        $entrega = $this->autorizar($planoEntregaId, $entregaId, OperacaoRegistroExecucao::EXCLUIR);
        $registro = $this->carregarRegistro($registroId, $entregaId);

        return DB::transaction(function () use ($entrega, $registro) {
            $this->entregaRepository->findByIdForUpdate($entrega->id);

            $this->registroRepository->delete($registro->id);

            $this->persistirCadeia($entrega, $this->calculadora->recalcular($this->dominiosDaEntrega($entrega->id)));

            return $entrega;
        });
    }

    private function autorizar(string $planoEntregaId, string $entregaId, OperacaoRegistroExecucao $operacao): PlanoEntregaEntrega
    {
        $plano = $this->authorizationValidator->validar($planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($planoEntregaId, $entregaId);
        $this->authorizationValidator->autorizarRegistroExecucao($plano, $entrega, (string) Auth::id());
        $this->validator->validarStatus($plano, $entrega, $operacao);

        return $entrega;
    }

    /**
     * Grava os acumulados recalculados (exceto o registro já gravado) e sincroniza
     * `planos_entregas_entregas.realizado` com o acumulado final.
     *
     * @param array<int, array<string, mixed>> $recalculados
     */
    private function persistirCadeia(PlanoEntregaEntrega $entrega, array $recalculados, ?string $registroGravadoId = null): void
    {
        $acumulados = $this->calculadora->acumuladosPersistidos($recalculados, $registroGravadoId);

        if ($acumulados !== []) {
            $this->registroRepository->updateAcumuladosEmLote($acumulados);
        }

        $chave = MetaValorHelper::chaveValor($this->tipoIndicador($entrega));

        $this->entregaRepository->update($entrega->id, [
            'realizado' => [$chave => $this->calculadora->acumuladoFinal($recalculados)],
        ]);
    }

    private function montarLinha(PlanoEntregaEntregaRegistroExecucao $registro, bool $podeGerir): RegistroExecucaoLinhaDTO
    {
        return new RegistroExecucaoLinhaDTO(
            id: $registro->id,
            periodoInicio: $this->formatarData($registro->periodo_inicio),
            periodoFim: $this->formatarData($registro->periodo_fim),
            realizadoPeriodo: (float) $registro->realizado_periodo,
            acumulado: (float) $registro->acumulado,
            detalhamento: $registro->detalhamento,
            registradoEm: $registro->created_at?->format('Y-m-d H:i:s'),
            responsavel: $registro->usuario?->nome_exibicao,
            podeGerir: $podeGerir,
        );
    }

    /**
     * Na leitura, a fonte de verdade do valor é o realizado_periodo.
     *
     * @return array<int, RegistroExecucaoDominio>
     */
    private function dominiosDaEntrega(string $entregaId): array
    {
        return array_map(
            fn (PlanoEntregaEntregaRegistroExecucao $registro) => new RegistroExecucaoDominio(
                id: $registro->id,
                periodoInicio: $this->formatarData($registro->periodo_inicio),
                periodoFim: $this->formatarData($registro->periodo_fim),
                realizadoInformado: (float) $registro->realizado_periodo,
                acumuladoInformado: null,
                detalhamento: $registro->detalhamento,
            ),
            $this->registroRepository->findByEntregaId($entregaId)->all(),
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

    private function carregarRegistro(string $registroId, string $entregaId): PlanoEntregaEntregaRegistroExecucao
    {
        $registro = $this->registroRepository->findByIdAndEntrega($registroId, $entregaId);

        if ($registro === null) {
            throw new NotFoundException('Registro de Execução não encontrado.');
        }

        return $registro;
    }

    private function tipoIndicador(PlanoEntregaEntrega $entrega): string
    {
        return $entrega->entrega?->tipo_indicador ?? TipoMeta::QUANTIDADE->value;
    }

    /** VALOR e tipos legados resultam em null (limite padrão). */
    private function tipoMeta(PlanoEntregaEntrega $entrega): ?TipoMeta
    {
        return TipoMeta::tryFrom($this->tipoIndicador($entrega));
    }

    private function dataFimEntrega(PlanoEntregaEntrega $entrega): ?string
    {
        return $entrega->data_fim !== null ? $this->formatarData($entrega->data_fim) : null;
    }

    private function formatarData(mixed $data): string
    {
        return Carbon::parse($data)->format(RegistroExecucaoDominio::DATA_FORMATO);
    }
}
