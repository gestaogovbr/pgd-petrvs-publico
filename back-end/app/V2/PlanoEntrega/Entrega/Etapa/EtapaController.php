<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etapa;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Entrega\Etapa\DTOs\SincronizarEtapasDTO;
use App\V2\PlanoEntrega\Entrega\Etapa\Validators\EtapaRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * #2431 RN42-44: gestão das Etapas da Entrega (to-do list no bloco Organização).
 */
class EtapaController extends Controller
{
    public function __construct(
        private readonly EtapaService $service,
    ) {}

    /** RN42-44: lista as Etapas da Entrega. */
    public function index(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $etapas = $this->service->listar($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $etapas]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** RN43: sincroniza o conjunto final de Etapas (inclusão/edição/remoção/reordenação). */
    public function sincronizar(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = EtapaRequestValidator::sincronizar($request);
            $dto = SincronizarEtapasDTO::fromArray($data, $planoEntregaId, $entregaId);
            $etapas = $this->service->sincronizar($dto);

            return response()->json(['success' => true, 'data' => $etapas], Response::HTTP_OK);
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
