<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlanoEntregaEntregaController extends Controller
{
    public function __construct(
        private readonly PlanoEntregaEntregaService $service,
    ) {}

    public function store(Request $request, string $planoEntregaId): JsonResponse
    {
        try {
            $data = PlanoEntregaEntregaRequestValidator::store($request);
            $dto = PlanoEntregaEntregaStoreDTO::fromArray($data, $planoEntregaId);
            $entrega = $this->service->store($dto, (string) Auth::id());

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
            $detalhe = $this->service->detalhe($planoEntregaId, $entregaId, (string) Auth::id());

            return response()->json(['success' => true, 'data' => $detalhe->toArray()]);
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
            $dto = PlanoEntregaEntregaUpdateDTO::fromArray($data);
            $entrega = $this->service->update($planoEntregaId, $entregaId, $dto, (string) Auth::id());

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
