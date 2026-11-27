<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaLegadoDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PlanoEntregaEntregaRepository
{
    public function __construct(
        private readonly PlanoEntregaEntregaReadRepositoryContract $readRepository,
        private readonly PlanoEntregaEntregaWriteRepositoryContract $writeRepository,
    ) {
    }

    public function findById(string $id): ?PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega|null */
        return $this->readRepository->findById($id);
    }

    public function findByIdAndPlano(string $id, string $planoEntregaId): ?PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega|null */
        return $this->readRepository->findByIdAndPlano($id, $planoEntregaId);
    }

    public function findByIdForUpdate(string $id): ?PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega|null */
        return $this->readRepository->findByIdForUpdate($id);
    }

    public function findByIdComRelacoes(string $id, string $planoEntregaId): ?PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega|null */
        return $this->readRepository->findByIdComRelacoes($id, $planoEntregaId);
    }

    public function findByIdAndPlanoComTipoIndicador(string $id, string $planoEntregaId): ?PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega|null */
        return $this->readRepository->findByIdAndPlanoComTipoIndicador($id, $planoEntregaId);
    }

    public function resumoEscalarEntrega(string $entregaId): ResumoEntregaDTO
    {
        return $this->readRepository->resumoEscalarEntrega($entregaId);
    }

    /**
     * #2495 RN40/RN42: entregas de um Plano de Entregas (para seleção de vínculo).
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarPorPlano(string $planoEntregaId): array
    {
        return $this->readRepository->listarPorPlano($planoEntregaId);
    }

    /**
     * #2495 RN48-50: encadeamento Unidade › Plano › Entrega + etiqueta, por id.
     *
     * @param list<string> $entregaIds
     * @return array<string, array{cadeia: list<string>, nome: string, etiqueta: ?string, unidade_id: string}>
     */
    public function dadosEncadeamento(array $entregaIds): array
    {
        return $this->readRepository->dadosEncadeamento($entregaIds);
    }

    /**
     * #2495 RN37/RN38/RN42: entregas que NÃO pertencem às unidades elegíveis.
     *
     * @param list<string> $entregaIds
     * @param list<string> $unidadeIdsElegiveis
     * @return list<string>
     */
    public function idsForaDasUnidades(array $entregaIds, array $unidadeIdsElegiveis): array
    {
        return $this->readRepository->idsForaDasUnidades($entregaIds, $unidadeIdsElegiveis);
    }

    /** @return array<int, array<string, mixed>> */
    public function participantesDaEntrega(string $entregaId): array
    {
        return $this->readRepository->participantesDaEntrega($entregaId);
    }

    /** @return array<int, array<string, mixed>> */
    public function contribuicoesIndividuais(string $entregaId): array
    {
        return $this->readRepository->contribuicoesIndividuais($entregaId);
    }

    /**
     * RN23-RN27: Planos de Trabalho com contribuição vinculada à entrega, com status,
     * vigência e flag de período avaliativo enviado à avaliação.
     *
     * @return list<\App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO>
     */
    public function ptsComContribuicaoParaValidacaoDatas(string $entregaId): array
    {
        return $this->readRepository->ptsComContribuicaoParaValidacaoDatas($entregaId);
    }

    /** @return array<int, array<string, mixed>> */
    public function registrosExecucaoIndividuais(string $entregaId, ?string $participanteId = null, ?string $periodoInicio = null, ?string $periodoFim = null): array
    {
        return $this->readRepository->registrosExecucaoIndividuais($entregaId, $participanteId, $periodoInicio, $periodoFim);
    }

    /** @return array<int, array{usuario_id: string, nome: string}> */
    public function participantesComRegistroIndividual(string $entregaId): array
    {
        return $this->readRepository->participantesComRegistroIndividual($entregaId);
    }

    /** @return LengthAwarePaginator<object{id: string, nome: string}> */
    public function usuariosElegiveisPontoFocal(string $unidadeId, ElegiveisPontoFocalQueryDTO $query): LengthAwarePaginator
    {
        return $this->readRepository->usuariosElegiveisPontoFocal($unidadeId, $query);
    }

    public function isUsuarioElegivelPontoFocal(string $unidadeId, string $usuarioId): bool
    {
        return $this->readRepository->isUsuarioElegivelPontoFocal($unidadeId, $usuarioId);
    }

    /** Próximo número identificador sequencial da Entrega (gerado pelo banco). */
    public function proximoNumero(): int
    {
        return $this->writeRepository->proximoNumero();
    }

    /** @return array<int, array{codigo: string, justificativa: ?string, data_hora: ?string, responsavel: ?string}> */
    public function historicoEntrega(string $entregaId): array
    {
        return $this->readRepository->historicoEntrega($entregaId);
    }

    public function buscarDadosLegado(string $entregaId): EntregaLegadoDTO
    {
        return $this->readRepository->buscarDadosLegado($entregaId);
    }

    /**
     * Cria a entrega e a retorna com a unidade demandante carregada.
     *
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega */
        return $this->writeRepository->create($attributes);
    }

    /**
     * Atualiza a entrega e a retorna com a unidade demandante carregada.
     *
     * @param array<string, mixed> $attributes
     */
    public function update(string $id, array $attributes): ?PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega|null */
        return $this->writeRepository->update($id, $attributes);
    }

    /**
     * #2498 RN85/RN87: cria uma Entrega vinculada a um Plano de Entregas (clonagem).
     *
     * @param array<string, mixed> $attributes
     */
    public function createForPlano(string $planoEntregaId, array $attributes): PlanoEntregaEntrega
    {
        /** @var PlanoEntregaEntrega */
        return $this->writeRepository->createForPlano($planoEntregaId, $attributes);
    }

    /**
     * #2498 RN87-IV: replica os vínculos (objetivos/processos) para a Entrega clonada.
     *
     * @param array<int, string> $objetivosIds
     * @param array<int, string> $processosIds
     */
    public function createVinculos(string $entregaId, array $objetivosIds, array $processosIds): void
    {
        $this->writeRepository->createVinculos($entregaId, $objetivosIds, $processosIds);
    }

    /**
     * #2498 RN87-IV: replica os vínculos de hierarquia (planos_entregas_entregas_vinculos)
     * para a Entrega clonada: entrega_id = nova entrega, entrega_vinculada_id = pai.
     *
     * @param array<int, string> $entregaVinculadaIds ids das entregas vinculadas
     */
    public function createVinculosEntregas(string $entregaId, array $entregaVinculadaIds): void
    {
        $this->writeRepository->createVinculosEntregas($entregaId, $entregaVinculadaIds);
    }

    /**
     * RN71/RN72: exclui (soft delete) a Entrega e as informações a ela diretamente
     * vinculadas (comentários, reações, progressos, produtos). Preserva o histórico.
     */
    public function deleteComDependencias(PlanoEntregaEntrega $entrega): void
    {
        $this->writeRepository->deleteComDependencias($entrega);
    }

    /**
     * RN19/RN37 (opção sistema): inicia a Entrega sem registrar histórico de situação,
     * definindo o início efetivo (RN46). Usado pelo disparo agendado.
     */
    public function iniciarPeloSistema(PlanoEntregaEntrega $entrega): void
    {
        $this->writeRepository->iniciarPeloSistema($entrega);
    }

    /**
     * #2498 RN85/RN87: Entregas de um plano com vínculos carregados, para clonagem.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, PlanoEntregaEntrega>
     */
    public function findAllByPlanoComVinculos(string $planoEntregaId): \Illuminate\Database\Eloquent\Collection
    {
        return $this->readRepository->findAllByPlanoComVinculos($planoEntregaId);
    }

    /**
     * RN19/RN37: Entregas elegíveis ao início automático na data de referência
     * (toggle habilitado, Incluída, data prevista de início alcançada e plano ATIVO).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, PlanoEntregaEntrega>
     */
    public function findElegiveisInicioAutomatico(string $dataRef): \Illuminate\Database\Eloquent\Collection
    {
        return $this->readRepository->findElegiveisInicioAutomatico($dataRef);
    }
}
