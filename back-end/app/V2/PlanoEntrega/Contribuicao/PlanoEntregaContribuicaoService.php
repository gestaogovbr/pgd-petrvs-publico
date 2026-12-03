<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao;

use App\Enums\StatusEnum;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidateException;
use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoAuthorizationValidator;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoStoreValidator;
use Illuminate\Support\Facades\Auth;

/**
 * #2461: definição das contribuições dos participantes (matriz Entrega ×
 * Participante) de um Plano de Entregas. A matriz é sempre derivada do estado
 * atual (entregas do plano + participantes da unidade); contribuições salvas que
 * não casam com esse estado são silenciosamente ignoradas (RN desacoplamento).
 *
 * RN25: acesso por escopo — chefia recursiva lê/edita tudo (COMPLETO);
 * participante da unidade lê/edita apenas a própria coluna (PROPRIA_COLUNA).
 */
class PlanoEntregaContribuicaoService
{
    public function __construct(
        private readonly PlanoEntregaContribuicaoAuthorizationValidator $gestaoValidator,
        private readonly PlanoEntregaContribuicaoStoreValidator $storeValidator,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly PlanoEntregaContribuicaoRepository $contribuicaoRepository,
    ) {}

    /**
     * RN25: status do PE em que a edição das contribuições é permitida
     * (alinha o backend à política de edição do front).
     *
     * @return list<string>
     */
    private static function statusEditaveis(): array
    {
        return [StatusEnum::INCLUIDO->value, StatusEnum::ATIVO->value];
    }

    /**
     * RN04-09/RN25: matriz para exibição no modal — entregas (linhas),
     * participantes (colunas) e células preenchidas com os valores salvos. A
     * chefia (escopo COMPLETO) recebe a matriz completa; o participante
     * (escopo PROPRIA_COLUNA) recebe apenas a própria coluna. O campo `escopo`
     * informa ao front o modo de exibição.
     *
     * @return array<string, mixed>
     */
    public function matriz(string $planoEntregaId): array
    {
        $escopo = $this->gestaoValidator->autorizarGestao($planoEntregaId, (string) Auth::id());
        $plano = $escopo->plano;

        $entregas = $this->montarEntregas($planoEntregaId);
        $participantes = $this->contribuicaoRepository->participantesDaUnidade($plano->unidade_id);
        $salvas = $this->contribuicaoRepository->matrizPorPlano($planoEntregaId);

        // RN25: no escopo PROPRIA_COLUNA, o participante vê apenas a própria coluna.
        if ($escopo->ehPropriaColuna()) {
            $usuarioId = (string) Auth::id();
            $participantes = array_values(array_filter(
                $participantes,
                fn (array $participante) => $participante['id'] === $usuarioId
            ));
        }

        return [
            'entregas' => $entregas,
            'participantes' => $participantes,
            'contribuicoes' => $this->celulasValidas($salvas, $entregas, $participantes),
            'escopo' => $escopo->escopo->value,
        ];
    }

    /**
     * RN11/RN18/RN25: substitui as contribuições do plano. A chefia (COMPLETO)
     * substitui a matriz inteira; o participante (PROPRIA_COLUNA) substitui
     * apenas as próprias células, preservando as dos demais. Disponível com o
     * PE em Rascunho (INCLUIDO) ou Em execução (ATIVO).
     */
    public function salvar(ContribuicaoStoreDTO $dto): void
    {
        $escopo = $this->gestaoValidator->autorizarGestao($dto->planoEntregaId, (string) Auth::id());
        $plano = $escopo->plano;
        $this->validarStatusEditavel($plano);
        $this->storeValidator->validar($dto, $plano);

        $linhas = $dto->linhasPersistiveis();

        if ($escopo->ehPropriaColuna()) {
            $usuarioId = (string) Auth::id();
            foreach ($linhas as $linha) {
                if ($linha['usuario_id'] !== $usuarioId) {
                    throw new ForbiddenException('Participante só pode definir contribuições da própria coluna.');
                }
            }

            $this->contribuicaoRepository->substituirDoPlanoParaUsuario($dto->planoEntregaId, $usuarioId, $linhas);
            return;
        }

        $this->contribuicaoRepository->substituirDoPlano($dto->planoEntregaId, $linhas);
    }

    /**
     * RN25: a edição das contribuições segue a política do front — permitida
     * com o PE em Rascunho (INCLUIDO) ou Em execução (ATIVO).
     */
    private function validarStatusEditavel(object $plano): void
    {
        $status = $plano->status instanceof \App\Enums\StatusEnum
            ? $plano->status->value
            : (string) $plano->status;

        if (!in_array($status, self::statusEditaveis(), true)) {
            throw new ValidateException('Contribuições só podem ser definidas com o Plano de Entregas em Rascunho ou Em execução.');
        }
    }

    /**
     * RN23/RN24/RN25/RN27: contribuições definidas pela chefia disponíveis para um
     * participante numa unidade, apenas de Plano de Entregas Em execução (ATIVO),
     * restritas às entregas com interseção de período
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
