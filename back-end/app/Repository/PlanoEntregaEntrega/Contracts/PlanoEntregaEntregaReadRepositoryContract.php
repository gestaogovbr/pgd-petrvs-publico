<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Contracts;

use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanoEntregaEntrega\Eloquent\EloquentPlanoEntregaEntregaReadRepository
 */
interface PlanoEntregaEntregaReadRepositoryContract
{
    /**
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findById(string|int $id): ?Model;

    /**
     * Busca uma entrega garantindo que pertence ao plano de entregas informado.
     *
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdAndPlano(string $id, string $planoEntregaId): ?Model;

    /**
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdComRelacoes(string $id, string $planoEntregaId): ?Model;

    /**
     * Busca a entrega com a relação de catálogo (tipo_indicador) carregada.
     *
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdAndPlanoComTipoIndicador(string $id, string $planoEntregaId): ?Model;

    public function resumoEscalarEntrega(string $entregaId): ResumoEntregaDTO;

    /** @return array<int, array<string, mixed>> */
    public function participantesDaEntrega(string $entregaId): array;

    /** @return array<int, array<string, mixed>> */
    public function contribuicoesIndividuais(string $entregaId): array;

    /** @return array<int, array<string, mixed>> */
    public function registrosExecucaoIndividuais(string $entregaId, ?string $participanteId = null, ?string $periodoInicio = null, ?string $periodoFim = null): array;

    /** @return array<int, array{usuario_id: string, nome: string}> */
    public function participantesComRegistroIndividual(string $entregaId): array;

    /** @return LengthAwarePaginator<object{id: string, nome: string}> */
    public function usuariosElegiveisPontoFocal(string $unidadeId, ElegiveisPontoFocalQueryDTO $query): LengthAwarePaginator;

    public function isUsuarioElegivelPontoFocal(string $unidadeId, string $usuarioId): bool;

    /** @return array<int, array{codigo: string, justificativa: ?string, data_hora: ?string, responsavel: ?string}> */
    public function historicoEntrega(string $entregaId): array;

    /**
     * #2498 RN85/RN87: Entregas de um plano com os vínculos (objetivos/processos)
     * carregados, para a clonagem. Ordenadas por hierarquia (pais antes dos filhos).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlanoEntregaEntrega>
     */
    public function findAllByPlanoComVinculos(string $planoEntregaId): \Illuminate\Database\Eloquent\Collection;
}
