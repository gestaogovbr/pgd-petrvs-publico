<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidateException;
use App\Repository\PlanoEntregaRepository;
use App\Repository\ProgramaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaStoreDTO;
use Carbon\Carbon;

class PlanoEntregaStoreValidator
{
    private const VIGENCIA_MINIMA_DIAS = 1;
    private const VIGENCIA_MAXIMA_DIAS = 366;

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
        private readonly ProgramaRepository $programaRepository,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
    ) {}

    public function validar(PlanoEntregaStoreDTO $dto): void
    {
        $this->validarUnidadeExecutoraAtiva($dto->unidadeId);
        $this->validarRegramentoExiste($dto->programaId);
        $this->validarVigencia($dto);
        $this->validarSobreposicao($dto);
    }

    /**
     * RN02: usuário com atribuição de gestão (chefia/substituta/delegado)
     * na unidade executora do Plano de Entregas.
     */
    public function validarAutorizacao(PlanoEntregaStoreDTO $dto): void
    {
        if (!$this->unidadeRepository->isUsuarioGestorRecursivo($dto->unidadeId, $dto->criacaoUsuarioId, true)) {
            throw new ForbiddenException('Usuário sem atribuição de gestão na unidade executora do plano de entregas.');
        }
    }

    private function validarUnidadeExecutoraAtiva(string $unidadeId): void
    {
        $unidade = $this->unidadeRepository->findById($unidadeId);

        if ($unidade === null) {
            throw new ValidateException('A unidade informada não foi encontrada.');
        }

        if (!is_null($unidade->data_inativacao)) {
            throw new ValidateException('A unidade está inativa.');
        }

        if (!$unidade->executora) {
            throw new ValidateException('A unidade não está habilitada como executora.');
        }
    }

    private function validarRegramentoExiste(string $programaId): void
    {
        if ($this->programaRepository->findById($programaId) === null) {
            throw new ValidateException('O Regramento informado não foi encontrado.');
        }
    }

    private function validarVigencia(PlanoEntregaStoreDTO $dto): void
    {
        $inicio = Carbon::parse($dto->dataInicio)->startOfDay();
        $fim = Carbon::parse($dto->dataFim)->startOfDay();

        if ($inicio->greaterThanOrEqualTo($fim)) {
            throw new ValidateException('A data de início deve ser anterior à data de fim.');
        }

        $dias = $inicio->diffInDays($fim) + 1;

        if ($dias < self::VIGENCIA_MINIMA_DIAS || $dias > self::VIGENCIA_MAXIMA_DIAS) {
            throw new ValidateException('O Plano de Entregas deve ter entre 1 e 366 dias.');
        }
    }

    private function validarSobreposicao(PlanoEntregaStoreDTO $dto): void
    {
        if ($this->planoEntregaRepository->existeSobreposicaoPeriodoNaUnidade($dto->unidadeId, $dto->dataInicio, $dto->dataFim)) {
            throw new ValidateException('Já existe Plano de Entregas para esta Unidade no período.');
        }
    }
}
