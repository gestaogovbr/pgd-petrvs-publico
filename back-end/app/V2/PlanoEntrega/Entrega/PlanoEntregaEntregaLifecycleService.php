<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Enums\EntregaSituacao;
use App\Enums\PlanoEntregaStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntregaProgressoRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\StatusJustificativaRepository;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ações de ciclo de vida da Entrega (#2499): Iniciar, Pausar, Continuar, Finalizar
 * e Cancelar finalização. Cada ação: autoriza (RN10) → valida guard de situação
 * (SituacaoPolicy) → aplica a transição e registra o histórico, em transação.
 */
class PlanoEntregaEntregaLifecycleService
{
    public function __construct(
        private readonly PlanoEntregaEntregaAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaEntregaRepository $entregaRepository,
        private readonly PlanoEntregaEntregaProgressoRepository $progressoRepository,
        private readonly PlanoEntregaEntregaSituacaoPolicy $situacaoPolicy,
        private readonly StatusJustificativaRepository $statusRepository,
    ) {}

    /** #2499 RN43-RN46: Iniciar (Incluída → Em andamento; plano Em execução). */
    public function iniciar(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, true);

        if (!$this->situacaoPolicy->podeIniciar($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser iniciada quando estiver na situação Incluída.');
        }

        return $this->aplicar($entrega, EntregaSituacao::EM_ANDAMENTO, 'Entrega iniciada.', [
            'iniciada_em' => now(),
        ]);
    }

    /** #2499 RN47-RN50: Pausar (Em andamento → Pausada), exige justificativa. */
    public function pausar(string $planoEntregaId, string $entregaId, string $justificativa): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, false);

        if (!$this->situacaoPolicy->podePausar($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser pausada quando estiver na situação Em andamento.');
        }

        return $this->aplicar($entrega, EntregaSituacao::PAUSADA, $justificativa);
    }

    /** #2499 RN51-RN53: Continuar (Pausada → Em andamento). */
    public function continuar(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, false);

        if (!$this->situacaoPolicy->podeContinuar($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser continuada quando estiver na situação Pausada.');
        }

        return $this->aplicar($entrega, EntregaSituacao::EM_ANDAMENTO, 'Entrega retomada.');
    }

    /** #2499 RN54-RN58: Finalizar (Em andamento/Pausada → Finalizada), exige ≥1 registro de execução. */
    public function finalizar(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, false);

        if (!$this->situacaoPolicy->podeFinalizar($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser finalizada quando estiver Em andamento ou Pausada.');
        }

        if ($this->progressoRepository->findLatestByEntregaId($entrega->id) === null) {
            throw new ValidateException('A Entrega só pode ser finalizada quando possuir ao menos um registro de execução.');
        }

        return $this->aplicar($entrega, EntregaSituacao::FINALIZADA, 'Entrega finalizada.', [
            'situacao_anterior_finalizacao' => $entrega->situacao->value,
            'finalizada_em' => now(),
        ]);
    }

    /** #2499 RN60-RN64: Cancelar finalização (Finalizada → situação anterior). */
    public function cancelarFinalizacao(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, false);

        if (!$this->situacaoPolicy->podeCancelarFinalizacao($entrega->situacao)) {
            throw new ValidateException('Só é possível cancelar a finalização quando a Entrega estiver Finalizada.');
        }

        $anterior = $entrega->situacao_anterior_finalizacao === EntregaSituacao::PAUSADA
            ? EntregaSituacao::PAUSADA
            : EntregaSituacao::EM_ANDAMENTO;

        return $this->aplicar($entrega, $anterior, 'Finalização cancelada.', [
            'situacao_anterior_finalizacao' => null,
            'finalizada_em' => null,
        ]);
    }

    /**
     * Autoriza a gestão da entrega e a carrega. Quando $exigePlanoEmExecucao,
     * valida também que o Plano de Entregas está Em execução (RN44).
     */
    private function autorizarECarregar(string $planoEntregaId, string $entregaId, bool $exigePlanoEmExecucao): PlanoEntregaEntrega
    {
        $plano = $this->authorizationValidator->validar($planoEntregaId, (string) Auth::id());

        if ($exigePlanoEmExecucao && $plano->status !== PlanoEntregaStatus::ATIVO->value) {
            throw new ValidateException('A ação só é permitida quando o Plano de Entregas estiver Em execução.');
        }

        $entrega = $this->entregaRepository->findByIdAndPlano($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $entrega;
    }

    /**
     * Aplica a nova situação, registra o histórico e persiste, em transação.
     *
     * @param array<string, mixed> $extra
     */
    private function aplicar(PlanoEntregaEntrega $entrega, EntregaSituacao $nova, string $justificativa, array $extra = []): PlanoEntregaEntrega
    {
        return DB::transaction(function () use ($entrega, $nova, $justificativa, $extra) {
            $this->statusRepository->create([
                'codigo' => $nova->value,
                'justificativa' => $justificativa,
                'usuario_id' => Auth::id(),
                'plano_entrega_entrega_id' => $entrega->id,
            ]);

            $atualizada = $this->entregaRepository->update($entrega->id, array_merge(['situacao' => $nova->value], $extra));

            return $atualizada ?? $entrega;
        });
    }
}
