<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Enums\PlanoEntregaStatus;
use App\Exceptions\DomainValidationException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\ProgramaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaRequestValidator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * Regras de negócio da edição do Plano de Entregas (#2498 RN16, RN22, RN07).
 *
 * Reversível: valida também a Unidade Executora e o Regramento porque a edição
 * permite alterá-los (ver PlanoEntregaUpdateDTO). Para torná-los imutáveis, remover
 * validarUnidadeExecutoraAtiva/validarRegramentoExiste e a checagem de sobreposição.
 */
class PlanoEntregaUpdateValidator
{
    private const VIGENCIA_MINIMA_DIAS = 1;
    private const VIGENCIA_MAXIMA_DIAS = 366;

    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly ProgramaRepository $programaRepository,
    ) {}

    public function validar(PlanoEntregaUpdateDTO $dto, PlanoEntrega $plano): void
    {
        $this->validarStatusEditavel($plano);
        $this->validarUnidadeExecutoraAtiva($dto->unidadeId);
        $this->validarRegramentoExiste($dto->programaId);
        $this->validarVigencia($dto);
        $this->validarSobreposicao($dto);
        $this->validarEntregasDentroDaVigencia($dto);
    }

    /**
     * RN29: o envio para homologação só é permitido quando todas as Entregas do
     * plano possuem os dados obrigatórios do cadastro. Reutiliza as mesmas regras
     * do formulário (PlanoEntregaEntregaRequestValidator::store), garantindo que a
     * integridade exigida no cadastro seja verificada sobre os dados persistidos.
     *
     * Agrega os erros de todas as Entregas numa única exceção estruturada
     * (`id da Entrega => mensagens`), em vez de interromper na primeira falha.
     */
    public function validarEntregasParaHomologacao(string $planoEntregaId): void
    {
        $entregas = $this->planoEntregaRepository->findAllEntregasCompletasByPlanoId($planoEntregaId);

        $erros = [];

        foreach ($entregas as $entrega) {
            $mensagens = $this->mensagensDeErroDaEntrega($entrega);

            if ($mensagens !== []) {
                $erros[(string) $entrega->getKey()] = $mensagens;
            }
        }

        if ($erros !== []) {
            throw new DomainValidationException('Existem Entregas incompletas.', $erros);
        }
    }

    /**
     * Mensagens de integridade de uma Entrega (vazia quando está completa).
     *
     * @return list<string>
     */
    private function mensagensDeErroDaEntrega(PlanoEntregaEntrega $entrega): array
    {
        $validator = Validator::make(
            PlanoEntregaEntregaStoreDTO::dadosParaValidacao($entrega),
            PlanoEntregaEntregaRequestValidator::rules(),
            PlanoEntregaEntregaRequestValidator::messages(),
        );

        return array_values($validator->errors()->all());
    }

    /** RN16: edição apenas em Rascunho ou Em execução. */
    private function validarStatusEditavel(PlanoEntrega $plano): void
    {
        $editaveis = [PlanoEntregaStatus::INCLUIDO->value, PlanoEntregaStatus::ATIVO->value];

        if (!in_array($plano->status, $editaveis, true)) {
            throw new ValidateException('A edição só é permitida para planos em Rascunho ou Em Execução.');
        }
    }

    /** RN07.I: unidade executora existente, ativa e habilitada como executora. */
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

    /** RN10: sem sobreposição de período na unidade, ignorando o próprio plano. */
    private function validarSobreposicao(PlanoEntregaUpdateDTO $dto): void
    {
        if ($this->planoEntregaRepository->existeSobreposicaoPeriodoNaUnidade($dto->unidadeId, $dto->dataInicio, $dto->dataFim, $dto->id)) {
            throw new ValidateException('Esta unidade já possui Plano de Entregas cadastrado para o período.');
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
