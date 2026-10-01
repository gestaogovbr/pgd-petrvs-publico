<?php

declare(strict_types=1);

namespace App\V2\Home\DataProviders;

use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaCienciaRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\PlanoTrabalhoConsolidacaoRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DataProviders\AvaliacaoPendentePEDataProvider;
use App\V2\PlanoEntrega\DataProviders\HomologacaoPendentePEDataProvider;
use App\V2\PlanoEntrega\DataProviders\RegistroExecucaoAtrasoPEDataProvider;
use App\V2\Home\DTOs\HomeRequestDTO;
use App\V2\Home\Traits\ResolveUnidades;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAssinaturaDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAvaliacaoDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMeuRegistroExecucaoDataProvider;

class PendenciasUsuario
{
    use ResolveUnidades;

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoTrabalhoRepository $planoTrabalhoRepository,
        private readonly PlanoTrabalhoConsolidacaoRepository $consolidacaoRepository,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly PlanoEntregaCienciaRepository $planoEntregaCienciaRepository,
        private readonly AguardandoMinhaAssinaturaDataProvider $aguardandoAssinatura,
        private readonly AguardandoMinhaAvaliacaoDataProvider $aguardandoAvaliacao,
        private readonly AguardandoMeuRegistroExecucaoDataProvider $aguardandoRegistroExecucao,
        private readonly AvaliacaoPendentePEDataProvider $avaliacaoPendentePE,
        private readonly HomologacaoPendentePEDataProvider $homologacaoPendentePE,
        private readonly RegistroExecucaoAtrasoPEDataProvider $registroExecucaoAtrasoPE,
    ) {}

    protected function getUnidadeRepository(): UnidadeRepository
    {
        return $this->unidadeRepository;
    }

    /**
     * @return array{
     *   assinaturas_pe_pendentes: int,
     *   assinaturas_pt_pendentes: int,
     *   registros_execucao_pe_atraso: int,
     *   registros_execucao_pt_atraso: int,
     *   avaliacoes_pt_pendentes: int,
     *   avaliacoes_pe_pendentes: int,
     *   ciencias_pe_pendentes: int,
     * }
     */
    public function getData(HomeRequestDTO $dto): array
    {
        $escopo = $this->resolverUnidades($dto);
        $subordinadasIds = array_slice($escopo, 1); // escopo sem a unidade raiz

        return [
            'assinaturas_pe_pendentes' => $this->planoEntregaRepository->countPlanosEntregaHomologacao($subordinadasIds),
            'assinaturas_pt_pendentes' => $this->planoTrabalhoRepository->countPlanosTrabalhoAssinatura($escopo, $dto->usuarioId),
            'registros_execucao_pe_atraso' => $this->planoEntregaRepository->countEntregasSemProgresso([$dto->unidadeId], PlanoEntrega::DATA_MUDANCA_REGRA_PE),
            'registros_execucao_pt_atraso' => $this->consolidacaoRepository->countConsolidacoesAtrasadas($dto->usuarioId, [$dto->unidadeId]),
            'avaliacoes_pt_pendentes' => $this->planoTrabalhoRepository->countAguardandoMinhaAvaliacao($escopo, $dto->usuarioId),
            'avaliacoes_pe_pendentes' => $this->planoEntregaRepository->countPlanosEntregaAvaliacao($subordinadasIds, PlanoEntrega::DATA_MUDANCA_REGRA_PE),
            'ciencias_pe_pendentes' => $this->planoEntregaCienciaRepository->countPendentesPorUnidades($escopo),
        ];
    }

    /**
     * Calcula pendências somando todas as unidades onde o usuário é diretamente chefia (titular ou substituto).
     * Para RE de PT em atraso: conta todos os REs atrasados das unidades (visão chefia) + os próprios (visão participante).
     *
     * @return array{
     *   assinaturas_pe_pendentes: int,
     *   assinaturas_pt_pendentes: int,
     *   registros_execucao_pe_atraso: int,
     *   registros_execucao_pt_atraso: int,
     *   avaliacoes_pt_pendentes: int,
     *   avaliacoes_pe_pendentes: int,
     *   ciencias_pe_pendentes: int,
     * }
     */
    public function getDataGlobal(string $usuarioId): array
    {
        $unidadesGerenciadas = $this->unidadeRepository->getUnidadesGerenciadas($usuarioId);
        $unidadeIds = $unidadesGerenciadas->pluck('id')->toArray();

        $reAtrasadosProprios = $this->aguardandoRegistroExecucao->count($usuarioId);

        if (empty($unidadeIds)) {
            return [
                'assinaturas_pe_pendentes' => 0,
                'assinaturas_pt_pendentes' => 0,
                'registros_execucao_pe_atraso' => 0,
                'registros_execucao_pt_atraso' => $reAtrasadosProprios,
                'avaliacoes_pt_pendentes' => 0,
                'avaliacoes_pe_pendentes' => 0,
                'ciencias_pe_pendentes' => 0,
            ];
        }

        return [
            'assinaturas_pe_pendentes' => $this->homologacaoPendentePE->count($usuarioId),
            'assinaturas_pt_pendentes' => $this->aguardandoAssinatura->count($usuarioId),
            // Registros de execução de PE competem ao gestor da própria unidade.
            'registros_execucao_pe_atraso' => $this->registroExecucaoAtrasoPE->count($usuarioId),
            'registros_execucao_pt_atraso' => $reAtrasadosProprios,
            'avaliacoes_pt_pendentes' => $this->aguardandoAvaliacao->count($usuarioId),
            'avaliacoes_pe_pendentes' => $this->avaliacaoPendentePE->count($usuarioId),
            'ciencias_pe_pendentes' => $this->planoEntregaCienciaRepository->countPendentesPorUnidades($unidadeIds),
        ];
    }
}
