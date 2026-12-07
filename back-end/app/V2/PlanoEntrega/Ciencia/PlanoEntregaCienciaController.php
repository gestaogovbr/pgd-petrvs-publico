<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Ciencia;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\Repository\PlanoEntregaCienciaRepository;
use App\Repository\UnidadeRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * #2461 RN29-RN31: pendências de Ciência de alterações do Plano de Entregas.
 */
class PlanoEntregaCienciaController extends Controller
{
    public function __construct(
        private readonly PlanoEntregaCienciaService $service,
        private readonly PlanoEntregaCienciaRepository $cienciaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    /** Lista as pendências de ciência das unidades geridas pelo usuário logado. */
    public function index(): JsonResponse
    {
        return $this->executarAcao(function () {
            $unidadeIds = $this->unidadeRepository
                ->getUnidadesGerenciadas((string) Auth::id())
                ->pluck('id')
                ->all();

            return $this->cienciaRepository->pendentesPorUnidades($unidadeIds);
        });
    }

    public function confirmar(string $cienciaId): JsonResponse
    {
        return $this->executarAcao(fn () => $this->service->confirmar($cienciaId));
    }

    private function executarAcao(callable $acao): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'data' => $acao()]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
