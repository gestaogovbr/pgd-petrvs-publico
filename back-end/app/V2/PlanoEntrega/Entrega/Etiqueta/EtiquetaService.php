<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etiqueta;

use App\Exceptions\NotFoundException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs\SincronizarEtiquetasDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * #2431 RN41: gestão das etiquetas da Entrega (bloco Organização da Entrega).
 *
 * - Lista as etiquetas disponíveis a partir do catálogo da unidade responsável pela
 *   Entrega e de suas unidades ascendentes (dedup por key).
 * - Sincroniza o conjunto de etiquetas da Entrega e incorpora as novas ao catálogo da
 *   unidade (permitindo criação de etiquetas — decisão do card).
 */
class EtiquetaService
{
    public function __construct(
        private readonly PlanoEntregaEntregaRepository $entregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaAuthorizationValidator $leituraAuthorizationValidator,
        private readonly PlanoEntregaEntregaAuthorizationValidator $gestaoAuthorizationValidator,
    ) {}

    /**
     * #2431 RN41: etiquetas disponíveis (catálogo da unidade + ascendentes), marcando
     * quais já estão aplicadas na Entrega.
     *
     * @return array{disponiveis: list<array<string, mixed>>, aplicadas: list<array<string, mixed>>}
     */
    public function disponiveis(string $planoEntregaId, string $entregaId): array
    {
        $plano = $this->leituraAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($planoEntregaId, $entregaId);

        $aplicadas = $this->normalizarLista($entrega->etiquetas);
        // RN41: o catálogo vem da Unidade responsável pelo PLANO DE ENTREGAS (+ ascendentes).
        $catalogo = $this->catalogoDaUnidade($plano->unidade_id);

        // Disponíveis = catálogo da unidade/ascendentes + as já aplicadas (que podem ter
        // sido criadas ad-hoc e ainda não constar no catálogo). Dedup por key.
        $disponiveis = $this->dedupPorKey(
            collect($catalogo)->concat($aplicadas)->all(),
        );

        return [
            'disponiveis' => $disponiveis,
            'aplicadas' => $aplicadas,
        ];
    }

    /**
     * #2431 RN41: substitui as etiquetas da Entrega pelo conjunto informado e incorpora
     * as novas ao catálogo da unidade responsável pelo Plano de Entregas. Autorização de
     * gestão (igual vínculos).
     *
     * @return list<array<string, mixed>>
     */
    public function sincronizar(SincronizarEtiquetasDTO $dto): array
    {
        $plano = $this->gestaoAuthorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $entrega = $this->carregarEntrega($dto->planoEntregaId, $dto->entregaId);
        $this->gestaoAuthorizationValidator->autorizarGestaoEntrega($entrega, (string) Auth::id());

        $etiquetas = $dto->toModelArray();

        return DB::transaction(function () use ($entrega, $plano, $etiquetas): array {
            $this->entregaRepository->update($entrega->id, ['etiquetas' => $etiquetas]);
            // RN41: as etiquetas pertencem à Unidade responsável pelo Plano de Entregas.
            $this->incorporarNovasAoCatalogo($plano->unidade_id, $etiquetas);

            return $etiquetas;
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
     * Catálogo de etiquetas da unidade da entrega + ascendentes (dedup por key).
     *
     * @return list<array<string, mixed>>
     */
    private function catalogoDaUnidade(string $unidadeId): array
    {
        return collect($this->unidadeRepository->linhaAscendente($unidadeId))
            ->map(fn (string $id) => $this->unidadeRepository->findById($id))
            ->filter()
            ->flatMap(fn ($unidade) => $this->normalizarLista($unidade->etiquetas))
            ->pipe(fn ($etiquetas) => $this->dedupPorKey($etiquetas->all()));
    }

    /**
     * Incorpora ao catálogo da unidade as etiquetas (por key) que ainda não existirem.
     *
     * @param list<array<string, mixed>> $etiquetas
     */
    private function incorporarNovasAoCatalogo(string $unidadeId, array $etiquetas): void
    {
        if ($etiquetas === []) {
            return;
        }

        $unidade = $this->unidadeRepository->findById($unidadeId);
        if ($unidade === null) {
            return;
        }

        $catalogoAtual = $this->normalizarLista($unidade->etiquetas);
        $keysExistentes = collect($catalogoAtual)->pluck('key');

        $novas = collect($etiquetas)
            ->reject(fn (array $e): bool => $keysExistentes->contains($e['key'] ?? null))
            ->values();

        if ($novas->isEmpty()) {
            return;
        }

        $this->unidadeRepository->update($unidadeId, [
            'etiquetas' => collect($catalogoAtual)->concat($novas)->all(),
        ]);
    }

    /**
     * Normaliza um valor possivelmente nulo/array/objeto em uma lista de etiquetas
     * válidas (arrays associativos com key não-vazia).
     *
     * O cast AsJson devolve stdClass ao ler do banco; aqui convertemos para array
     * associativo para uniformizar o tratamento (merge/dedup) com os dados do request.
     *
     * @return list<array<string, mixed>>
     */
    private function normalizarLista(mixed $valor): array
    {
        return collect(is_iterable($valor) ? $valor : [])
            ->map(static fn ($e): array => (array) $e)
            ->filter(static fn (array $e): bool => ($e['key'] ?? '') !== '')
            ->values()
            ->all();
    }

    /**
     * Deduplica uma lista de etiquetas por key, preservando a primeira ocorrência.
     *
     * @param list<array<string, mixed>> $etiquetas
     * @return list<array<string, mixed>>
     */
    private function dedupPorKey(array $etiquetas): array
    {
        return collect($etiquetas)
            ->unique(static fn (array $e): string => (string) ($e['key'] ?? ''))
            ->values()
            ->all();
    }
}
