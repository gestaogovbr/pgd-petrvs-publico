<?php

namespace App\V2\PlanoTrabalho;

use App\Http\Controllers\Controller;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMeuRegistroExecucaoDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAssinaturaDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAvaliacaoDataProvider;
use App\V2\PlanoTrabalho\DataProviders\MinhasPendenciasDataProvider;
use App\V2\PlanoTrabalho\Validators\PlanoTrabalhoRequestValidator;
use App\V2\PlanoTrabalho\PlanoTrabalhoService;
use App\Exceptions\Contracts\IBaseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlanoTrabalhoController extends Controller
{
    public function __construct(
        private readonly PlanoTrabalhoService $service,
        private readonly AguardandoMinhaAssinaturaDataProvider $aguardandoAssinatura,
        private readonly AguardandoMinhaAvaliacaoDataProvider $aguardandoAvaliacao,
        private readonly AguardandoMeuRegistroExecucaoDataProvider $aguardandoRegistroExecucao,
        private readonly MinhasPendenciasDataProvider $minhasPendencias,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $data = PlanoTrabalhoRequestValidator::index($request);
            $result = $this->service->index($data);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $data = PlanoTrabalhoRequestValidator::store($request);
            $entity = $this->service->store($data);
            return response()->json(['success' => true, 'data' => $entity], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $data = PlanoTrabalhoRequestValidator::update($request);
            $entity = $this->service->update($id, $data);
            return response()->json(['success' => true, 'data' => $entity]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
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
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $this->service->destroy($id);
            return response()->json(['success' => true]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function statuses(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->service->statuses()]);
    }

    public function cancelar(Request $request, string $id): JsonResponse
    {
        try {
            $data = PlanoTrabalhoRequestValidator::cancelar($request);
            $plano = $this->service->cancelar($id, $data['justificativa']);

            return response()->json(['success' => true, 'data' => $plano]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function encerrar(Request $request, string $id): JsonResponse
    {
        try {
            $data = PlanoTrabalhoRequestValidator::encerrar($request);
            $plano = $this->service->encerrar($id, $data['justificativa']);

            return response()->json(['success' => true, 'data' => $plano]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function arquivar(string $id): JsonResponse
    {
        try {
            $plano = $this->service->arquivar($id);

            return response()->json(['success' => true, 'data' => $plano]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function desarquivar(string $id): JsonResponse
    {
        try {
            $plano = $this->service->desarquivar($id);

            return response()->json(['success' => true, 'data' => $plano]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function clonar(string $id): JsonResponse
    {
        try {
            $plano = $this->service->clonar($id);

            return response()->json(['success' => true, 'data' => $plano], Response::HTTP_CREATED);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            Log::error(throwableToArrayLog($e));
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function aguardandoMinhaAssinatura(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);
            $orderBy = $request->input('order_by');
            $orderDir = $request->input('order_dir');

            $result = $this->aguardandoAssinatura->buscar(Auth::id(), $page, $perPage, $orderBy, $orderDir, $this->unidadeDaSessao($request));

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function aguardandoMinhaAvaliacao(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);
            $orderBy = $request->input('order_by');
            $orderDir = $request->input('order_dir');

            $result = $this->aguardandoAvaliacao->buscar(Auth::id(), $page, $perPage, $orderBy, $orderDir, $this->unidadeDaSessao($request));

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function aguardandoMeuRegistroExecucao(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);
            $orderBy = $request->input('order_by');
            $orderDir = $request->input('order_dir');

            $result = $this->aguardandoRegistroExecucao->buscar(Auth::id(), $page, $perPage, $this->unidadeDaSessao($request), $orderBy, $orderDir);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function minhasPendencias(Request $request): JsonResponse
    {
        try {
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('size', 15);
            $orderBy = $request->input('order_by');
            $orderDir = $request->input('order_dir');

            $result = $this->minhasPendencias->buscar(Auth::id(), $page, $perPage, $orderBy, $orderDir, $this->unidadeDaSessao($request));

            return response()->json(['success' => true, 'data' => $result]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** @return string[] */
    private function unidadeDaSessao(Request $request): array
    {
        $unidadeId = $request->query('unidade_id');
        if (!is_string($unidadeId) || $unidadeId === '') {
            return [];
        }

        return [$unidadeId];
    }
}
