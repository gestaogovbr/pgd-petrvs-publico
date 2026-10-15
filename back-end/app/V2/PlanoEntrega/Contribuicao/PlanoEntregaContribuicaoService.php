<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao;

use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoAuthorizationValidator;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoStoreValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;

/**
 * #2461: definição das contribuições dos participantes (matriz Entrega ×
 * Participante) de um Plano de Entregas. A matriz é sempre derivada do estado
 * atual (entregas do plano + participantes da unidade); contribuições salvas que
 * não casam com esse estado são silenciosamente ignoradas (RN desacoplamento).
 */
class PlanoEntregaContribuicaoService
{
    public function __construct(
        private readonly PlanoEntregaAuthorizationValidator $leituraValidator,
        private readonly PlanoEntregaContribuicaoAuthorizationValidator $gestaoValidator,
        private readonly PlanoEntregaContribuicaoStoreValidator $storeValidator,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly PlanoEntregaContribuicaoRepository $contribuicaoRepository,
    ) {}

    /**
     * RN04-09: matriz para exibição no modal — entregas (linhas), participantes
     * (colunas) e células preenchidas com os valores salvos.
     *
     * @return array<string, mixed>
     */
    public function matriz(string $planoEntregaId): array
    {
        $plano = $this->leituraValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());

        $entregas = $this->montarEntregas($planoEntregaId);
        $participantes = $this->contribuicaoRepository->participantesDaUnidade($plano->unidade_id);
        $salvas = $this->contribuicaoRepository->matrizPorPlano($planoEntregaId);

        return [
            'entregas' => $entregas,
            'participantes' => $participantes,
            'contribuicoes' => $this->celulasValidas($salvas, $entregas, $participantes),
        ];
    }

    /**
     * RN11/RN18: substitui integralmente as contribuições do plano.
     */
    public function salvar(ContribuicaoStoreDTO $dto): void
    {
        $plano = $this->gestaoValidator->autorizarGestao($dto->planoEntregaId, (string) Auth::id());
        $this->storeValidator->validar($dto, $plano);

        $this->contribuicaoRepository->substituirDoPlano($dto->planoEntregaId, $dto->linhasPersistiveis());
    }

    /**
     * RN23/RN24/RN27: contribuições definidas pela chefia disponíveis para um
     * participante numa unidade, restritas às entregas com interseção de período
     * com a vigência informada (consumo na criação do PT).
     *
     * @return array<int, array{plano_entrega_entrega_id: string, descricao: string, percentual: float}>
     */
    public function disponiveisParaParticipante(string $usuarioId, string $unidadeId, string $planoInicio, string $planoFim): array
    {
        return $this->contribuicaoRepository->disponiveisParaParticipante($usuarioId, $unidadeId, $planoInicio, $planoFim);
    }

    /**
     * @return array<int, array{id: string, descricao: string}>
     */
    private function montarEntregas(string $planoEntregaId): array
    {
        return array_map(fn (array $entrega) => [
            'id' => (string) $entrega['id'],
            'descricao' => (string) ($entrega['descricao'] ?? ''),
        ], $this->planoEntregaRepository->resumoEntregasPorPlano($planoEntregaId));
    }

    /**
     * Filtra as contribuições salvas para o cruzamento entregas × participantes
     * atuais, descartando células órfãs (entrega removida ou participante que saiu
     * da unidade).
     *
     * @param array<string, array<string, float>> $salvas
     * @param array<int, array{id: string, descricao: string}> $entregas
     * @param array<int, array{id: string, nome: string}> $participantes
     * @return array<int, array{plano_entrega_entrega_id: string, usuario_id: string, percentual: float}>
     */
    private function celulasValidas(array $salvas, array $entregas, array $participantes): array
    {
        $entregasValidas = array_column($entregas, 'id');
        $participantesValidos = array_column($participantes, 'id');

        $celulas = [];
        foreach ($entregasValidas as $entregaId) {
            foreach ($participantesValidos as $usuarioId) {
                $percentual = $salvas[$entregaId][$usuarioId] ?? null;
                if ($percentual === null) {
                    continue;
                }
                $celulas[] = [
                    'plano_entrega_entrega_id' => $entregaId,
                    'usuario_id' => $usuarioId,
                    'percentual' => $percentual,
                ];
            }
        }

        return $celulas;
    }
}
