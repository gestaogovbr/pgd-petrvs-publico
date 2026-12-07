<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntrega\Contracts;

use App\Models\PlanoEntrega;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

interface PlanoEntregaWriteRepositoryContract
{
    /**
     * @param array<string, mixed> $attributes
     * @return PlanoEntrega
     */
    public function create(array $attributes): Model;

    /**
     * @param array<string, mixed> $attributes
     * @return PlanoEntrega|null
     */
    public function update(string|int $id, array $attributes): ?Model;

    public function delete(string|int $id): bool;

    public function agendarEnvio(PlanoEntrega $planoEntrega, Carbon $dataAgendamento): void;

    public function registrarTentativa(PlanoEntrega $planoEntrega): void;

    public function registrarSucesso(PlanoEntrega $planoEntrega): void;

    public function registrarInsucesso(PlanoEntrega $planoEntrega, string $mensagem): void;

    public function registrarConclusao(PlanoEntrega $planoEntrega, string $mensagem): void;

    public function registrarLog(PlanoEntrega $planoEntrega, string $mensagem): void;

    public function garantirCodUnidadeAutorizadora(PlanoEntrega $planoEntrega, string $tenantId): void;

    public function atualizarCodUnidadeAutorizadora(string $codUnidadeAutorizadora, bool $somenteSemCodigo = false): int;
}
