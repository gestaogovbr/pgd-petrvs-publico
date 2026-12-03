<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\SincronizarVinculosDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\VinculoNavegacaoQueryDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\Validators\VinculoRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * #2495: Modal de Gerenciamento de Vínculos da Entrega.
 */
class VinculoController extends Controller
{
    public function __construct(
        private readonly VinculoService $service,
    ) {}

    /** #2495 RN45-51: vínculos cadastrados (4 seções, com encadeamento). */
    public function index(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $secoes = $this->service->vinculosCadastrados($planoEntregaId, $entregaId);

            return response()->json(['success' => true, 'data' => $secoes]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** #2495 RN17/RN24-42: navegação progressiva da coluna "Incluir Vínculo". */
    public function navegacao(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        try {
            $data = VinculoRequestValidator::navegacao($request);
            $query = VinculoNavegacaoQueryDTO::fromRequest($data, $planoEntregaId, $entregaId);
            $nodes = $this->service->navegar($query);

            return response()->json(['success' => true, 'data' => $nodes]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** #2495: sincroniza (diff) os vínculos de Planejamento Institucional. */
    public function sincronizarPlanejamento(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        return $this->sincronizar($request, $planoEntregaId, $entregaId, TipoVinculo::PLANEJAMENTO);
    }

    /** #2495: sincroniza (diff) os vínculos de Cadeia de Valor. */
    public function sincronizarCadeiaValor(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        return $this->sincronizar($request, $planoEntregaId, $entregaId, TipoVinculo::CADEIA_VALOR);
    }

    /** #2495: sincroniza (diff) os vínculos com Entregas de unidades sup./sub. */
    public function sincronizarEntregas(Request $request, string $planoEntregaId, string $entregaId): JsonResponse
    {
        return $this->sincronizar($request, $planoEntregaId, $entregaId, TipoVinculo::ENTREGA_SUPERIOR);
    }

    private function sincronizar(Request $request, string $planoEntregaId, string $entregaId, TipoVinculo $tipo): JsonResponse
    {
        try {
            $data = VinculoRequestValidator::sincronizar($request);
            $dto = SincronizarVinculosDTO::fromArray($data, $planoEntregaId, $entregaId, $tipo);
            $resultado = $this->service->sincronizar($dto);

            return response()->json(['success' => true, 'data' => $resultado], Response::HTTP_OK);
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
