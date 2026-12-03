<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\Rules\AfterOrEqualField;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlanoEntregaContribuicaoController extends Controller
{
    public function __construct(
        private readonly PlanoEntregaContribuicaoService $service,
    ) {}

    public function index(Request $request, string $planoEntregaId): JsonResponse
    {
        try {
            $matriz = $this->service->matriz($planoEntregaId);

            return response()->json(['success' => true, 'data' => $matriz]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function salvar(Request $request, string $planoEntregaId): JsonResponse
    {
        try {
            $data = PlanoEntregaContribuicaoRequestValidator::salvar($request);
            $dto = ContribuicaoStoreDTO::fromArray($data, $planoEntregaId);
            $this->service->salvar($dto);

            return response()->json(['success' => true], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * RN23/RN27: contribuições definidas pela chefia disponíveis para um
     * participante numa unidade (consumo na criação do PT).
     */
    public function disponiveisChefia(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'usuario_id' => ['required', 'uuid'],
                'unidade_id' => ['required', 'uuid'],
                'data_inicio' => ['required', 'date'],
                'data_fim' => ['required', 'date', new AfterOrEqualField('data_inicio', 'A data de fim deve ser igual ou posterior à data de início.')],
            ]);

            $contribuicoes = $this->service->disponiveisParaParticipante(
                $validated['usuario_id'],
                $validated['unidade_id'],
                $validated['data_inicio'],
                $validated['data_fim'],
            );

            return response()->json(['success' => true, 'data' => $contribuicoes]);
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
