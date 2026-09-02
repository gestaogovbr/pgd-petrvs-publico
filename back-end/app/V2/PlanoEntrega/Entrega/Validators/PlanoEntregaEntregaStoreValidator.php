<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Validators;

use App\Enums\RepeticaoUnidade;
use App\Exceptions\ValidateException;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use Carbon\Carbon;

class PlanoEntregaEntregaStoreValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function validar(PlanoEntregaEntregaStoreDTO $dto): void
    {
        $this->validarPlanoEntregaExiste($dto->planoEntregaId);
        $this->validarDemandanteExiste($dto->demandanteId);
        self::validarRepeticaoPeriodica(
            $dto->repeticaoAtiva,
            $dto->repeticaoValor,
            $dto->repeticaoUnidade,
            $dto->dataInicio,
            $dto->dataFim,
        );
    }

    private function validarPlanoEntregaExiste(string $planoEntregaId): void
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if (!$plano) {
            throw new ValidateException('O Plano de Entregas informado não foi encontrado.');
        }
    }

    private function validarDemandanteExiste(string $demandanteId): void
    {
        $unidade = $this->unidadeRepository->findById($demandanteId);

        if (!$unidade) {
            throw new ValidateException('A unidade demandante informada não foi encontrada.');
        }
    }

    /**
     * Validação de repetição periódica (RN36-43).
     * Método estático para reuso no UpdateValidator.
     */
    public static function validarRepeticaoPeriodica(
        bool $repeticaoAtiva,
        ?int $repeticaoValor,
        ?RepeticaoUnidade $repeticaoUnidade,
        string $dataInicio,
        string $dataFim,
    ): void {
        if (!$repeticaoAtiva) {
            return;
        }

        if ($repeticaoValor === null || $repeticaoUnidade === null) {
            throw new ValidateException('Quando a repetição está ativa, o valor e a unidade são obrigatórios.');
        }

        $inicio = Carbon::parse($dataInicio)->startOfDay();
        $fim = Carbon::parse($dataFim)->startOfDay();

        $diasTotais = $fim->diffInDays($inicio) + 1; // RN37: inclui data inicial e final
        $diasPorPeriodo = $repeticaoValor * $repeticaoUnidade->diasPorUnidade();

        if ($diasPorPeriodo <= 0) {
            throw new ValidateException('A configuração de repetição é inválida.');
        }

        $resto = $diasTotais % $diasPorPeriodo;

        if ($resto !== 0) {
            throw new ValidateException(
                'A última repetição da meta deve ter como limite a data prevista para o fim da Entrega. '
                . 'Ajuste as configurações de repetição ou o período previsto para o fim da Entrega.'
            );
        }
    }
}
