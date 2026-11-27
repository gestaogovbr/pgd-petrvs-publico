<?php

namespace App\V2\PlanoEntrega;

use App\Exceptions\Contracts\IBaseException;
use App\Exceptions\DomainValidationException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoStoreDTO;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoCancelamentoDTO;
use App\V2\PlanoEntrega\Avaliacao\PlanoEntregaAvaliacaoService;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoRequestValidator;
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
        private readonly PlanoEntregaLifecycleService $lifecycleService,
        private readonly PlanoEntregaAvaliacaoService $avaliacaoService,
        private readonly AvaliacaoPendentePEDataProvider $avaliacaoPendente,
        private readonly HomologacaoPendentePEDataProvider $homologacaoPendente,
        private readonly RegistroExecucaoAtrasoPEDataProvider $registroExecucaoAtraso,
        private readonly VigentesPEDataProvider $vigentes,
    ) {}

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

    public function store(Request $request): JsonResponse
    {
        try {
            $data = PlanoEntregaRequestValidator::store($request);
            $entity = $this->service->store($data);

            return response()->json(['success' => true, 'data' => $entity], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $result = $this->service->show($id);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function legado(string $id): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'data' => $this->service->legado($id)]);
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
            $this->service->enriquecerComDadosGerenciais($result);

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
            $this->service->enriquecerComDadosGerenciais($result);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function notasAvaliacao(string $id): JsonResponse
    {
        try {
            $notas = $this->service->notasAvaliacao($id);

            return response()->json(['success' => true, 'data' => $notas]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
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
            $this->service->enriquecerComDadosGerenciais($result);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function avaliar(Request $request, string $id): JsonResponse
    {
        try {
            $data = PlanoEntregaAvaliacaoRequestValidator::store($request);
            $dto = PlanoEntregaAvaliacaoStoreDTO::fromArray($data, $id, (string) Auth::id());
            $avaliacao = $this->avaliacaoService->avaliar($dto);

            return response()->json(['success' => true, 'data' => ['id' => $avaliacao->id]], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function cancelarAvaliacao(Request $request, string $id): JsonResponse
    {
        try {
            $data = PlanoEntregaAvaliacaoRequestValidator::cancelar($request);
            $dto = PlanoEntregaAvaliacaoCancelamentoDTO::fromArray($data, $id, (string) Auth::id());
            $plano = $this->avaliacaoService->cancelarAvaliacao($dto);

            return response()->json(['success' => true, 'data' => $plano]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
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
            $this->service->enriquecerComDadosGerenciais($result);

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

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $data = PlanoEntregaRequestValidator::update($request);
            $dto = \App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO::fromArray($data, $id);
            $plano = $this->lifecycleService->editar($dto);

            return response()->json(['success' => true, 'data' => $plano]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function enviarHomologacao(string $id): JsonResponse
    {
        return $this->executarAcao(fn() => $this->lifecycleService->enviarHomologacao($id));
    }

    public function enviarAvaliacao(string $id): JsonResponse
    {
        return $this->executarAcao(fn() => $this->lifecycleService->enviarAvaliacao($id));
    }

    public function cancelarEnvioAvaliacao(string $id): JsonResponse
    {
        return $this->executarAcao(fn() => $this->lifecycleService->cancelarEnvioAvaliacao($id));
    }

    public function cancelarHomologacao(string $id): JsonResponse
    {
        return $this->executarAcao(fn() => $this->lifecycleService->cancelarHomologacao($id));
    }

    public function homologar(string $id): JsonResponse
    {
        return $this->executarAcao(fn() => $this->lifecycleService->homologar($id));
    }

    public function arquivar(string $id): JsonResponse
    {
        return $this->executarAcao(fn() => $this->lifecycleService->arquivar($id));
    }

    public function desarquivar(string $id): JsonResponse
    {
        return $this->executarAcao(fn() => $this->lifecycleService->desarquivar($id));
    }

    public function excluir(string $id): JsonResponse
    {
        return $this->executarAcao(function () use ($id) {
            $this->lifecycleService->excluir($id);

            return null;
        });
    }

    /**
     * Executa uma ação de ciclo de vida aplicando a ordem padrão de captura de exceções.
     */
    private function executarAcao(callable $acao): JsonResponse
    {
        try {
            $data = $acao();

            return response()->json(['success' => true, 'data' => $data]);
        } catch (DomainValidationException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'errors' => $e->getErrors(),
            ], $e->getCode());
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
