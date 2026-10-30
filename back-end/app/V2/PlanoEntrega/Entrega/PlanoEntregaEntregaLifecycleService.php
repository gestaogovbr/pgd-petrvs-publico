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
use App\Repository\PlanoTrabalhoEntregaRepository;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ações de ciclo de vida da Entrega (#2499): Iniciar, Pausar, Continuar, Finalizar
 * e Cancelar finalização. Cada ação: autoriza (RN10) → valida guard de situação
 * (SituacaoPolicy) → aplica a transição via StatusTemplate (semântica + histórico),
 * em transação.
 */
class PlanoEntregaEntregaLifecycleService
{
    public function __construct(
        private readonly PlanoEntregaEntregaAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaEntregaRepository $entregaRepository,
        private readonly PlanoEntregaEntregaProgressoRepository $progressoRepository,
        private readonly PlanoEntregaEntregaSituacaoPolicy $situacaoPolicy,
        private readonly PlanoTrabalhoEntregaRepository $planoTrabalhoEntregaRepository,
    ) {}

    /** #2499 RN43-RN46: Iniciar (Incluída → Em andamento; plano Em execução). */
    public function iniciar(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, true);

        if (!$this->situacaoPolicy->podeIniciar($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser iniciada quando estiver na situação Incluída.');
        }

        return DB::transaction(function () use ($entrega) {
            StatusTemplate::iniciada($entrega);

            return $entrega;
        });
    }

    /** #2499 RN47-RN50: Pausar (Em andamento → Pausada), exige justificativa. */
    public function pausar(string $planoEntregaId, string $entregaId, string $justificativa): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, false);

        if (!$this->situacaoPolicy->podePausar($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser pausada quando estiver na situação Em andamento.');
        }

        return DB::transaction(function () use ($entrega, $justificativa) {
            StatusTemplate::pausada($entrega, $justificativa);

            return $entrega;
        });
    }

    /** #2499 RN51-RN53: Continuar (Pausada → Em andamento). */
    public function continuar(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, false);

        if (!$this->situacaoPolicy->podeContinuar($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser continuada quando estiver na situação Pausada.');
        }

        return DB::transaction(function () use ($entrega) {
            StatusTemplate::continuada($entrega);

            return $entrega;
        });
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

        return DB::transaction(function () use ($entrega) {
            StatusTemplate::finalizada($entrega);

            return $entrega;
        });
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

        return DB::transaction(function () use ($entrega, $anterior) {
            StatusTemplate::finalizacaoCancelada($entrega, $anterior);

            return $entrega;
        });
    }

    /**
     * RN66-RN72: exclui (soft delete) definitivamente a Entrega. Guard: situação
     * Incluída, Em andamento ou Pausada (RN67); para as situações Em andamento e
     * Pausada, exige também a ausência de contribuição em Plano de Trabalho
     * não-cancelado (RN68/RN69). A exclusão remove a Entrega e as informações a ela
     * diretamente vinculadas (RN71/RN72), preservando o histórico de situação.
     */
    public function excluir(string $planoEntregaId, string $entregaId): void
    {
        $entrega = $this->autorizarECarregar($planoEntregaId, $entregaId, false);

        if (!$this->situacaoPolicy->podeExcluir($entrega->situacao)) {
            throw new ValidateException('A Entrega só pode ser excluída quando estiver na situação Incluída, Em andamento ou Pausada.');
        }

        if ($this->situacaoPolicy->exigeAusenciaContribuicaoParaExcluir($entrega->situacao)
            && $this->planoTrabalhoEntregaRepository->possuiContribuicaoEmPlanoNaoCancelado($entrega->id)) {
            throw new ValidateException('A Entrega não pode ser excluída porque possui contribuições registradas em Planos de Trabalho.');
        }

        DB::transaction(function () use ($entrega) {
            $this->entregaRepository->deleteComDependencias($entrega);
        });
    }

    /**
     * Autoriza a gestão da entrega e a carrega. Quando $exigePlanoEmExecucao,
     * valida também que o Plano de Entregas está Em execução (RN44).
     */
    private function autorizarECarregar(string $planoEntregaId, string $entregaId, bool $exigePlanoEmExecucao): PlanoEntregaEntrega
    {
        $plano = $this->authorizationValidator->validar($planoEntregaId, (string) Auth::id());

        $this->authorizationValidator->autorizarCicloVida($plano, (string) Auth::id());

        if ($exigePlanoEmExecucao && $plano->status !== PlanoEntregaStatus::ATIVO->value) {
            throw new ValidateException('A ação só é permitida quando o Plano de Entregas estiver Em execução.');
        }

        $entrega = $this->entregaRepository->findByIdAndPlano($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $entrega;
    }
}
