<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\DTOs;

use App\Exceptions\ValidateException;

class PlanoEntregaIndexDTO
{
    public function __construct(
        public readonly ?string $dataInicio,
        public readonly ?string $dataFim,
        public readonly bool $vigentes,
        public readonly bool $arquivados,
        public readonly ?array $unidadesId,
        public readonly bool $subordinadas,
        public readonly ?int $numero,
        public readonly ?string $nome,
        public readonly ?string $status,
        public readonly int $page,
        public readonly int $perPage,
        public readonly ?string $usuarioLogadoId = null,
        public readonly ?string $orderBy = null,
        public readonly ?string $orderDir = null,
    ) {}

    public function withUnidadesId(array $unidadesId): self
    {
        return new self(
            dataInicio: $this->dataInicio,
            dataFim: $this->dataFim,
            vigentes: $this->vigentes,
            arquivados: $this->arquivados,
            unidadesId: $unidadesId,
            subordinadas: $this->subordinadas,
            numero: $this->numero,
            nome: $this->nome,
            status: $this->status,
            page: $this->page,
            perPage: $this->perPage,
            usuarioLogadoId: $this->usuarioLogadoId,
            orderBy: $this->orderBy,
            orderDir: $this->orderDir,
        );
    }

    /**
     * #2288 RN-id: busca somente pelo ID (numero). Descarta os demais filtros da
     * tela (período, vigentes, arquivados, nome, status, subordinadas e a unidade
     * explícita do filtro), preservando apenas o escopo de permissões do usuário
     * (`unidadesId` restrito pelo indexValidator, pagination e ordenação).
     */
    public function somentePorNumero(): self
    {
        return new self(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: $this->unidadesId,
            subordinadas: false,
            numero: $this->numero,
            nome: null,
            status: null,
            page: $this->page,
            perPage: $this->perPage,
            usuarioLogadoId: $this->usuarioLogadoId,
            orderBy: $this->orderBy,
            orderDir: $this->orderDir,
        );
    }

    public static function fromRequest(array $data, ?string $usuarioLogadoId = null): self
    {
        $filters = $data['filters'] ?? [];
        $filters['page'] = $data['page'] ?? 1;
        $filters['size'] = $data['size'] ?? 15;
        $filters['usuarioLogadoId'] = $usuarioLogadoId;
        $filters['order_by'] = $data['order_by'] ?? null;
        $filters['order_dir'] = $data['order_dir'] ?? null;

        return self::fromArray($filters);
    }

    public static function fromArray(array $filters): self
    {
        $dataInicio = $filters['data_inicio'] ?? null;
        $dataFim = $filters['data_fim'] ?? null;
        $vigentes = (bool) ($filters['vigentes'] ?? false);
        $arquivados = (bool) ($filters['arquivados'] ?? false);
        $unidadesId = $filters['unidade_id'] ?? null;
        if (is_string($unidadesId)) {
            $unidadesId = [$unidadesId];
        }
        $numero = isset($filters['numero']) ? (int) $filters['numero'] : null;
        $nome = $filters['nome'] ?? null;
        $status = $filters['status'] ?? null;
        $usuarioLogadoId = $filters['usuarioLogadoId'] ?? null;
        $subordinadas = (bool) ($filters['subordinadas'] ?? false);

        $possuiFiltro = $dataInicio || $dataFim || $vigentes || $arquivados
            || $numero || $nome || $status || $unidadesId || $subordinadas
            || $usuarioLogadoId;

        if (!$possuiFiltro) {
            throw new ValidateException("Informe ao menos um filtro para a busca.");
        }

        return new self(
            dataInicio: $dataInicio,
            dataFim: $dataFim,
            vigentes: $vigentes,
            arquivados: $arquivados,
            unidadesId: $unidadesId,
            subordinadas: $subordinadas,
            numero: $numero,
            nome: $nome,
            status: $status,
            page: (int) ($filters['page'] ?? 1),
            perPage: (int) ($filters['size'] ?? 15),
            usuarioLogadoId: $usuarioLogadoId,
            orderBy: $filters['order_by'] ?? null,
            orderDir: $filters['order_dir'] ?? null,
        );
    }
}
