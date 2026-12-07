<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoStoreDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlanoEntregaEntregaRegistroExecucaoController extends Controller
{
    public function __construct(
        private readonly PlanoEntregaEntregaRegistroExecucaoService $service,
    ) {}

    public function index(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $historico = $this->service->historico($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $historico]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function store(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = RegistroExecucaoRequestValidator::store($request);
            $dto = RegistroExecucaoStoreDTO::fromArray($data, $planoEntregaId, $entregaId);
            $this->service->store($dto);

            $historico = $this->service->historico($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $historico], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function update(Request $request, string $planoEntregaId, string $entregaId, string $registroId): JsonResponse
    {
        try {
            $data = RegistroExecucaoRequestValidator::update($request);
            $dto = RegistroExecucaoUpdateDTO::fromArray($data, $planoEntregaId, $entregaId, $registroId);
            $this->service->update($dto);

            $historico = $this->service->historico($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $historico], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function destroy(string $planoEntregaId, string $entregaId, string $registroId): JsonResponse
    {
        try {
            $this->service->delete($planoEntregaId, $entregaId, $registroId);

            $historico = $this->service->historico($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $historico]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
