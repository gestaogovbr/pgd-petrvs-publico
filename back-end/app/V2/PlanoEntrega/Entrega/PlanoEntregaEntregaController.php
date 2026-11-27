<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\RegistrosExecucaoIndividuaisQueryDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlanoEntregaEntregaController extends Controller
{
    public function __construct(
        private readonly PlanoEntregaEntregaService $service,
        private readonly PlanoEntregaEntregaLifecycleService $lifecycleService,
    ) {}

    public function store(Request $request, string $planoEntregaId): JsonResponse
    {
        try {
            $data = PlanoEntregaEntregaRequestValidator::store($request);
            $dto = PlanoEntregaEntregaStoreDTO::fromArray($data, $planoEntregaId);
            $entrega = $this->service->store($dto);

            return response()->json(['success' => true, 'data' => $entrega], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function show(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $detalhe = $this->service->detalhe($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $detalhe->toArray()]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function legado(string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $legado = $this->service->legado($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $legado->toArray()]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function registrosExecucaoIndividuais(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $query = RegistrosExecucaoIndividuaisQueryDTO::fromArray($request->all(), $planoEntregaId, $entregaId);
            $dados = $this->service->registrosExecucaoIndividuais($query);

            return response()->json(['success' => true, 'data' => $dados]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function elegiveisPontoFocal(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = PlanoEntregaEntregaRequestValidator::elegiveisPontoFocal($request);
            $query = ElegiveisPontoFocalQueryDTO::fromRequest($data, $planoEntregaId, $entregaId);
            $elegiveis = $this->service->elegiveisPontoFocal($query);

            return response()->json(['success' => true, 'data' => $elegiveis]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function definirPontoFocal(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = PlanoEntregaEntregaRequestValidator::pontoFocal($request);
            $dto = DefinirPontoFocalDTO::fromArray($data, $planoEntregaId, $entregaId);
            $entrega = $this->service->definirPontoFocal($dto);

            return response()->json(['success' => true, 'data' => $entrega], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function iniciar(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        return $this->executarAcaoSituacao(fn () => $this->lifecycleService->iniciar($planoEntregaId, $entregaId));
    }

    public function pausar(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = PlanoEntregaEntregaRequestValidator::pausar($request);
            $entrega = $this->lifecycleService->pausar($planoEntregaId, $entregaId, $data['justificativa']);

            return response()->json(['success' => true, 'data' => $entrega], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function continuar(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        return $this->executarAcaoSituacao(fn () => $this->lifecycleService->continuar($planoEntregaId, $entregaId));
    }

    public function finalizar(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        return $this->executarAcaoSituacao(fn () => $this->lifecycleService->finalizar($planoEntregaId, $entregaId));
    }

    public function cancelarFinalizacao(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        return $this->executarAcaoSituacao(fn () => $this->lifecycleService->cancelarFinalizacao($planoEntregaId, $entregaId));
    }

    public function destroy(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $this->lifecycleService->excluir($planoEntregaId, $entregaId);

            return response()->json(['success' => true], Response::HTTP_OK);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Executa uma ação de situação sem corpo de request e padroniza o tratamento de erros.
     */
    private function executarAcaoSituacao(callable $acao): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'data' => $acao()], Response::HTTP_OK);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function update(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = PlanoEntregaEntregaRequestValidator::update($request);
            $dto = PlanoEntregaEntregaUpdateDTO::fromArray($data, $planoEntregaId, $entregaId);
            $entrega = $this->service->update($dto);

            return response()->json(['success' => true, 'data' => $entrega], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
