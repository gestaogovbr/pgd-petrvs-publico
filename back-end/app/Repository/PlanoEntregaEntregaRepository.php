<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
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
     * #2498 RN85/RN87: Entregas de um plano com vínculos carregados, para clonagem.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, PlanoEntregaEntrega>
     */
    public function findAllByPlanoComVinculos(string $planoEntregaId): \Illuminate\Database\Eloquent\Collection
    {
        return $this->readRepository->findAllByPlanoComVinculos($planoEntregaId);
    }
}
