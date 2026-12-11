<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etiqueta;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs\SincronizarEtiquetasDTO;
use App\V2\PlanoEntrega\Entrega\Etiqueta\Validators\EtiquetaRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * #2431 RN41: gestão das etiquetas da Entrega (bloco Organização da Entrega).
 */
class EtiquetaController extends Controller
{
    public function __construct(
        private readonly EtiquetaService $service,
    ) {}

    /** RN41: etiquetas disponíveis (catálogo da unidade + ascendentes) + aplicadas. */
    public function disponiveis(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = $this->service->disponiveis($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $data]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** RN41: sincroniza o conjunto de etiquetas da Entrega (permite criar novas). */
    public function sincronizar(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = EtiquetaRequestValidator::sincronizar($request);
            $dto = SincronizarEtiquetasDTO::fromArray($data, $planoEntregaId, $entregaId);
            $etiquetas = $this->service->sincronizar($dto);

            return response()->json(['success' => true, 'data' => $etiquetas], Response::HTTP_OK);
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
