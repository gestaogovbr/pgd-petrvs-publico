<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO;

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

    /** @return array{items: array<int, array{id: string, nome: string}>, total: int} */
    public function usuariosElegiveisPontoFocal(string $unidadeId, ElegiveisPontoFocalQueryDTO $query): array
    {
        return $this->readRepository->usuariosElegiveisPontoFocal($unidadeId, $query);
    }

    public function isUsuarioElegivelPontoFocal(string $unidadeId, string $usuarioId): bool
    {
        return $this->readRepository->isUsuarioElegivelPontoFocal($unidadeId, $usuarioId);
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
}
