<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etapa;

use App\Exceptions\NotFoundException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\Etapa\DTOs\SincronizarEtapasDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * #2431 RN42-44: gestão das Etapas da Entrega (to-do list no bloco Organização).
 *
 * As etapas ficam na coluna JSON `checklist` da entrega, no shape { id, texto, checked },
 * reutilizando a mesma estrutura já consumida pelo fluxo legado.
 */
class EtapaService
{
    public function __construct(
        private readonly PlanoEntregaEntregaRepository $entregaRepository,
        private readonly PlanoEntregaAuthorizationValidator $leituraAuthorizationValidator,
        private readonly PlanoEntregaEntregaAuthorizationValidator $gestaoAuthorizationValidator,
    ) {}

    /**
     * #2431 RN42-44: lista as Etapas da Entrega, na ordem persistida.
     *
     * @return list<array<string, mixed>>
     */
    public function listar(string $planoEntregaId, string $entregaId): array
    {
        $this->leituraAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($planoEntregaId, $entregaId);

        return $this->normalizarEtapas($entrega->checklist);
    }

    /**
     * #2431 RN43: substitui as Etapas da Entrega pelo conjunto informado (inclusões,
     * edições, remoções e reordenação em uma única operação). Autorização de gestão.
     *
     * @return list<array<string, mixed>>
     */
    public function sincronizar(SincronizarEtapasDTO $dto): array
    {
        $plano = $this->gestaoAuthorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($dto->planoEntregaId, $dto->entregaId);
        $this->gestaoAuthorizationValidator->autorizarCicloVida($plano, (string) Auth::id());

        $etapas = $dto->toModelArray();

        return DB::transaction(function () use ($entrega, $etapas): array {
            $this->entregaRepository->update($entrega->id, ['checklist' => $etapas]);

            return $etapas;
        });
    }

    private function carregarEntrega(string $planoEntregaId, string $entregaId): PlanoEntregaEntrega
    {
        $entrega = $this->entregaRepository->findByIdAndPlano($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        return $entrega;
    }

    /**
     * Normaliza o valor da coluna checklist (o cast AsJson devolve stdClass ao ler)
     * em uma lista de etapas no shape { id, texto, checked }.
     *
     * @return list<array<string, mixed>>
     */
    private function normalizarEtapas(mixed $valor): array
    {
        return collect(is_iterable($valor) ? $valor : [])
            ->map(static fn ($e): array => (array) $e)
            ->filter(static fn (array $e): bool => ($e['texto'] ?? '') !== '')
            ->map(static fn (array $e): array => [
                'id' => (string) ($e['id'] ?? ''),
                'texto' => (string) ($e['texto'] ?? ''),
                'checked' => (bool) ($e['checked'] ?? false),
            ])
            ->values()
            ->all();
    }
}
