<?php

namespace App\V2\PlanoEntrega;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\DataProviders\AvaliacaoPendentePEDataProvider;
use App\V2\PlanoEntrega\DataProviders\HomologacaoPendentePEDataProvider;
use App\V2\PlanoEntrega\DataProviders\RegistroExecucaoAtrasoPEDataProvider;
use App\V2\PlanoEntrega\DataProviders\VigentesPEDataProvider;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * TODO: a extensão de `Controller` (base V1) é apenas momentânea. Este controller deve se
 * tornar uma classe stand-alone no futuro, sem herdar do controller base do Laravel/V1,
 * alinhando-se ao padrão V2 (controller apenas orquestra request → DTO → service → JSON).
 */
class PlanoEntregaController extends Controller
{
    public function __construct(
        private readonly PlanoEntregaService $service,
        private readonly AvaliacaoPendentePEDataProvider $avaliacaoPendente,
        private readonly HomologacaoPendentePEDataProvider $homologacaoPendente,
        private readonly RegistroExecucaoAtrasoPEDataProvider $registroExecucaoAtraso,
        private readonly VigentesPEDataProvider $vigentes,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $request->validate([
                'page' => ['sometimes', 'integer', 'min:1'],
                'size' => ['sometimes', 'integer', 'min:1', 'max:100'],
                'order_by' => ['sometimes', 'string'],
                'order_dir' => ['sometimes', 'string', 'in:asc,desc'],
                'filters' => ['sometimes', 'array'],
                'filters.data_inicio' => ['sometimes', 'date'],
                'filters.data_fim' => ['sometimes', 'date'],
                'filters.vigentes' => ['sometimes', 'boolean'],
                'filters.arquivados' => ['sometimes', 'boolean'],
                'filters.subordinadas' => ['sometimes', 'boolean'],
                'filters.unidade_id' => ['sometimes'],
                'filters.numero' => ['sometimes', 'integer'],
                'filters.nome' => ['sometimes', 'string', 'max:256'],
                'filters.status' => ['sometimes', 'string'],
            ]);

            $result = $this->service->index($data);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }


    public function avaliacaoPendente(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);

            $result = $this->avaliacaoPendente->buscar(Auth::id(), $page, $perPage);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function homologacaoPendente(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);

            $result = $this->homologacaoPendente->buscar(Auth::id(), $page, $perPage);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function registroExecucaoAtraso(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);

            $result = $this->registroExecucaoAtraso->buscar(Auth::id(), $page, $perPage);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function vigentes(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);

            $result = $this->vigentes->buscar(Auth::id(), $page, $perPage);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function buscarEntregasPorPlano(Request $request, string $planoEntregaId): JsonResponse
    {
        try {
            $validatedId = PlanoEntregaRequestValidator::buscarEntregasPorPlano($planoEntregaId);
            $dto = new PlanoEntregaEntregaBuscaDTO($validatedId);
            $result = $this->service->buscarEntregasPorPlano($dto);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function buscarPorUnidade(Request $request): JsonResponse
    {
        try {
            $data = PlanoEntregaRequestValidator::buscarPorUnidade($request);
            $dto = PlanoEntregaBuscaDTO::fromArray($data);
            $result = $this->service->buscarPorUnidade($dto);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
