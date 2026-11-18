<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Enums\StatusEnum;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO;
use Carbon\Carbon;

class PlanoEntregaEntregaUpdateValidator
{
    // RN24: mensagem de bloqueio por PT concluído ou período avaliativo enviado à avaliação.
    private const MSG_PT_CONCLUIDO_OU_AVALIATIVO = 'Não é possível alterar as datas da Entrega porque existem contribuições vinculadas a Planos de Trabalho concluídos ou a períodos avaliativos que estão aguardando avaliação ou já foram avaliados.';

    // RN27: mensagem de bloqueio por falta de interseção com a vigência dos PTs.
    private const MSG_SEM_INTERSECAO = 'As novas datas da Entrega devem possuir pelo menos um dia de interseção com o período de vigência dos Planos de Trabalho que possuem contribuição vinculada à Entrega.';

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaEntregaRepository $planoEntregaRepository,
    ) {}

    public function validar(PlanoEntregaEntregaUpdateDTO $dto, PlanoEntregaEntrega $entrega): void
    {
        $this->validarDemandanteExiste($dto->demandanteId);

        // TODO: Validar restrições de edição baseadas no ciclo de vida da entrega (RN51)

        // RN23-RN27: validação de datas contra os Planos de Trabalho com contribuição
        // vinculada, apenas quando as datas mudam em relação ao valor salvo.
        $this->validarAlteracaoDatas($dto, $entrega);

        PlanoEntregaEntregaStoreValidator::validarRepeticaoPeriodica(
            $dto->repeticaoAtiva,
            $dto->repeticaoValor,
            $dto->repeticaoUnidade,
            $dto->dataInicio,
            $dto->dataFim,
        );
    }

    /**
     * RN23-RN27: valida as datas da Entrega contra os Planos de Trabalho (PTs) com
     * contribuição vinculada, apenas quando data_inicio ou data_fim mudam em relação
     * ao valor salvo. RN23 tem precedência sobre a RN25/RN26 (interseção).
     */
    private function validarAlteracaoDatas(PlanoEntregaEntregaUpdateDTO $dto, PlanoEntregaEntrega $entrega): void
    {
        $novoInicio = $this->normalizarData($dto->dataInicio);
        $novoFim = $this->normalizarData($dto->dataFim);
        $antigoInicio = $this->normalizarData((string) $entrega->data_inicio);
        $antigoFim = $entrega->data_fim !== null ? $this->normalizarData((string) $entrega->data_fim) : null;

        if ($novoInicio === $antigoInicio && $novoFim === $antigoFim) {
            return;
        }

        $pts = $this->planoEntregaRepository->ptsComContribuicaoParaValidacaoDatas($entrega->id);

        // RN23: bloqueia quando existe contribuição em PT concluído, ou em PT em
        // execução com período avaliativo enviado à avaliação (RN23.I e RN23.II).
        if ($this->existePtConcluidoOuAvaliativoEnviado($pts)) {
            throw new ValidateException(self::MSG_PT_CONCLUIDO_OU_AVALIATIVO);
        }

        // RN25/RN26: as novas datas devem ter pelo menos 1 dia de interseção com a
        // vigência de cada PT com contribuição vinculada.
        foreach ($pts as $pt) {
            if ($this->semIntersecao($novoInicio, $novoFim, $pt)) {
                throw new ValidateException(self::MSG_SEM_INTERSECAO);
            }
        }
    }

    /**
     * RN23.I: PT CONCLUIDO; RN23.II: PT ATIVO (Em execução) com pelo menos um
     * período avaliativo Aguardando Avaliação (CONCLUIDO) ou Avaliado (AVALIADO)
     * relacionado à contribuição da entrega.
     *
     * @param list<\App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO> $pts
     */
    private function existePtConcluidoOuAvaliativoEnviado(array $pts): bool
    {
        foreach ($pts as $pt) {
            if ($pt->bloqueiaAlteracaoDatas()) {
                return true;
            }
        }

        return false;
    }

    /**
     * RN25/RN26: interseção existe quando novo_inicio <= pt.data_fim e
     * novo_fim >= pt.data_inicio. data_fim nula da Entrega é tratada como aberta.
     */
    private function semIntersecao(string $novoInicio, string $novoFim, PlanoTrabalhoValidacaoDatasDTO $pt): bool
    {
        if ($pt->dataFim !== null && $novoInicio > $pt->dataFim) {
            return true;
        }

        return $pt->dataInicio !== null && $novoFim < $pt->dataInicio;
    }

    private function normalizarData(string $data): string
    {
        return Carbon::parse($data)->format('Y-m-d');
    }

    private function validarDemandanteExiste(string $demandanteId): void
    {
        $unidade = $this->unidadeRepository->findById($demandanteId);

        if (!$unidade) {
            throw new ValidateException('A unidade demandante informada não foi encontrada.');
        }
    }
}
