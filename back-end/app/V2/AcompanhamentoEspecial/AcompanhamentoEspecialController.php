<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial;

use App\Exceptions\Contracts\IBaseException;
use App\Exceptions\ServerException;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialIndexDTO;
use App\V2\AcompanhamentoEspecial\Validators\AcompanhamentoEspecialRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AcompanhamentoEspecialController extends Controller
{
    public function __construct(
        private readonly AcompanhamentoEspecialService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $dto = AcompanhamentoEspecialIndexDTO::fromValidatedRequest(
                AcompanhamentoEspecialRequestValidator::index($request),
                (string) $usuario->getKey(),
            );

            $result = $this->service->index($dto, $usuario);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], 422);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function marcar(string $entregaId): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $marcacao = $this->service->marcar((string) $usuario->getKey(), $entregaId);

            return response()->json(['success' => true, 'data' => [
                'id' => $marcacao->id,
                'plano_entrega_entrega_id' => $marcacao->plano_entrega_entrega_id,
                'marcado' => true,
                'categoria_id' => $marcacao->categoria_id,
            ]], Response::HTTP_CREATED);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function desmarcar(string $entregaId): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $this->service->desmarcar((string) $usuario->getKey(), $entregaId);

            return response()->json(['success' => true]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function marcacoes(Request $request): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $data = AcompanhamentoEspecialRequestValidator::marcacoes($request);
            $ids = $data['entrega_ids'] ?? [];
            $marcados = $this->service->marcacoes((string) $usuario->getKey(), $ids);

            return response()->json(['success' => true, 'data' => ['ids' => $marcados]]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], 422);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function categorias(): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $categorias = $this->service->listarCategorias((string) $usuario->getKey());

            return response()->json(['success' => true, 'data' => $categorias]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function criarCategoria(Request $request): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $data = AcompanhamentoEspecialRequestValidator::categoria($request);
            $categoria = $this->service->criarCategoria(
                (string) $usuario->getKey(),
                (string) $data['nome'],
                $data['entrega_id'] ?? null,
            );

            return response()->json(['success' => true, 'data' => [
                'id' => $categoria->id,
                'nome' => $categoria->nome,
                'cor' => $categoria->cor,
            ]], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], 422);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function renomearCategoria(Request $request, string $id): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $data = AcompanhamentoEspecialRequestValidator::categoria($request);
            $categoria = $this->service->renomearCategoria(
                (string) $usuario->getKey(),
                $id,
                (string) $data['nome'],
            );

            return response()->json(['success' => true, 'data' => [
                'id' => $categoria->id,
                'nome' => $categoria->nome,
                'cor' => $categoria->cor,
            ]]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], 422);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function excluirCategoria(string $id): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $this->service->excluirCategoria((string) $usuario->getKey(), $id);

            return response()->json(['success' => true]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function associarCategoria(Request $request, string $entregaId): JsonResponse
    {
        try {
            $usuario = $this->usuario();
            $data = AcompanhamentoEspecialRequestValidator::associarCategoria($request);
            $marcacao = $this->service->associarCategoria(
                (string) $usuario->getKey(),
                $entregaId,
                $data['categoria_id'] ?? null,
            );

            return response()->json(['success' => true, 'data' => [
                'categoria_id' => $marcacao->categoria_id,
            ]]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], 422);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function usuario(): Usuario
    {
        $usuario = AuthenticatedUsuario::logged();
        if ($usuario === null) {
            throw new ServerException('CapacidadeStore', 'Usuário não autenticado.');
        }

        return $usuario;
    }
}
