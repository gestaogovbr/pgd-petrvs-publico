<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Enums\PlanoEntregaStatus;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use Carbon\Carbon;

/**
 * Regras de negócio da edição do Plano de Entregas (ciclo-de-vida.md RN16, RN22, RN07).
 */
class PlanoEntregaUpdateValidator
{
    private const VIGENCIA_MINIMA_DIAS = 1;
    private const VIGENCIA_MAXIMA_DIAS = 366;

    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
    ) {}

    public function validar(PlanoEntregaUpdateDTO $dto, PlanoEntrega $plano): void
    {
        $this->validarStatusEditavel($plano);
        $this->validarVigencia($dto);
        $this->validarEntregasDentroDaVigencia($dto);
    }

    /** RN16: edição apenas em Rascunho ou Em execução. */
    private function validarStatusEditavel(PlanoEntrega $plano): void
    {
        $editaveis = [PlanoEntregaStatus::INCLUIDO->value, PlanoEntregaStatus::ATIVO->value];

        if (!in_array($plano->status, $editaveis, true)) {
            throw new ValidateException('A edição só é permitida para planos em Rascunho ou Em Execução.');
        }
    }

    /** RN07: início anterior ao fim e vigência entre 1 e 366 dias. */
    private function validarVigencia(PlanoEntregaUpdateDTO $dto): void
    {
        $inicio = Carbon::parse($dto->dataInicio)->startOfDay();
        $fim = Carbon::parse($dto->dataFim)->startOfDay();

        if ($inicio->greaterThanOrEqualTo($fim)) {
            throw new ValidateException('A data de início não pode ser maior que a data final.');
        }

        $dias = $inicio->diffInDays($fim) + 1;

        if ($dias < self::VIGENCIA_MINIMA_DIAS || $dias > self::VIGENCIA_MAXIMA_DIAS) {
            throw new ValidateException('O Plano de Entregas deverá ter duração entre 1 e 366 dias.');
        }
    }

    /** RN22: a redução da vigência não pode deixar entregas fora do período do plano. */
    private function validarEntregasDentroDaVigencia(PlanoEntregaUpdateDTO $dto): void
    {
        if ($this->planoEntregaRepository->existeEntregaForaDoPeriodo($dto->id, $dto->dataInicio, $dto->dataFim)) {
            throw new ValidateException('As datas das Entregas devem estar compreendidas na vigência do Plano de Entregas.');
        }
    }
}
