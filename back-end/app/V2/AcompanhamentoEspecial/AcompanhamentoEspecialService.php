<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial;

use App\Enums\EntregaSituacao;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;
use App\Repository\AcompanhamentoEspecialRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialCategoriaDTO;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialEntregaRowDTO;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialFiltroUnidadeDTO;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialGrupoDTO;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialIndexDTO;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialIndexResultDTO;
use App\V2\AcompanhamentoEspecial\DTOs\UnidadeHierarquiaDTO;
use App\V2\AcompanhamentoEspecial\Support\CategoriaAgrupamentoAssembler;
use App\V2\AcompanhamentoEspecial\Support\CategoriaCorPalette;
use App\V2\AcompanhamentoEspecial\Support\EntregaRowFilter;
use App\V2\AcompanhamentoEspecial\Support\EntregaRowSorter;
use App\V2\AcompanhamentoEspecial\Support\UnidadeAgrupamentoAssembler;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaSituacaoPolicy;
use Illuminate\Support\Facades\DB;

class AcompanhamentoEspecialService
{
    public function __construct(
        private readonly AcompanhamentoEspecialRepository $repository,
        private readonly UnidadeAgrupamentoAssembler $unidadeAgrupamento,
        private readonly CategoriaAgrupamentoAssembler $categoriaAgrupamento,
        private readonly EntregaRowSorter $sorter,
        private readonly PlanoEntregaEntregaReadRepositoryContract $entregaRead,
        private readonly PlanoEntregaEntregaSituacaoPolicy $situacaoPolicy,
    ) {}

    public function index(AcompanhamentoEspecialIndexDTO $dto): AcompanhamentoEspecialIndexResultDTO
    {
        $hoje = now();
        $rows = $this->repository->queryEntregasMarcadas(
            $dto->usuarioId,
            null,
            null,
            null,
        )->all();

        $participantesPorEntrega = $this->repository->participantesPorEntregas(
            array_map(static fn ($row): string => (string) $row->id, $rows),
        );

        $marcadas = array_map(function ($row) use ($participantesPorEntrega, $hoje) {
            $situacao = EntregaSituacao::tryFrom((string) ($row->situacao ?? '')) ?? EntregaSituacao::INCLUIDA;
            $complementar = $this->situacaoPolicy->situacaoComplementar(
                $situacao,
                isset($row->data_inicio) ? (string) $row->data_inicio : null,
                isset($row->data_fim) ? (string) $row->data_fim : null,
                $hoje,
            );

            return AcompanhamentoEspecialEntregaRowDTO::fromQueryRow(
                $row,
                $participantesPorEntrega[(string) $row->id] ?? [],
                $complementar,
            );
        }, $rows);

        $filtroUnidades = $this->filtrosUnidade($marcadas);
        $categorias = $this->mapCategorias($this->repository->listCategorias($dto->usuarioId)->all());

        $entregas = array_values(array_filter(
            $marcadas,
            function (AcompanhamentoEspecialEntregaRowDTO $entrega) use ($dto): bool {
                if ($dto->unidadeId !== null && $entrega->unidade_id !== $dto->unidadeId) {
                    return false;
                }
                if ($dto->categoriaId === AcompanhamentoEspecialConstantes::GRUPO_SEM_CATEGORIA_ID) {
                    return $entrega->categoria_id === null;
                }
                if ($dto->categoriaId !== null && $entrega->categoria_id !== $dto->categoriaId) {
                    return false;
                }

                return true;
            },
        ));

        $entregas = (new EntregaRowFilter())->filtrar($entregas, $dto->gridFilters);
        $entregas = $this->sorter->sort($entregas, $dto->orderBy);

        $grupos = $dto->agrupamento === AcompanhamentoEspecialConstantes::AGRUPAMENTO_CATEGORIA
            ? $this->categoriaAgrupamento->agrupar($entregas)
            : $this->unidadeAgrupamento->agrupar($entregas, $this->carregarUnidades($entregas));

        $grupos = $this->ordenarEntregasNosGrupos($grupos, $dto->orderBy);

        return new AcompanhamentoEspecialIndexResultDTO(
            agrupamento: $dto->agrupamento,
            grupos: $grupos,
            filtroUnidades: $filtroUnidades,
            categorias: $categorias,
            totalEntregas: count($entregas),
        );
    }

    public function marcar(string $usuarioId, string $entregaId): AcompanhamentoEspecialEntrega
    {
        $entrega = $this->entregaRead->findById($entregaId);
        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $existente = $this->repository->findMarcacao($usuarioId, $entregaId);
        if ($existente !== null) {
            if ($existente->marcado) {
                return $existente;
            }
            $atualizado = $this->repository->updateMarcacao($existente->id, ['marcado' => true]);

            return $atualizado ?? $existente;
        }

        return $this->repository->createMarcacao([
            'usuario_id' => $usuarioId,
            'plano_entrega_entrega_id' => $entregaId,
            'categoria_id' => null,
            'marcado' => true,
        ]);
    }

    public function desmarcar(string $usuarioId, string $entregaId): AcompanhamentoEspecialEntrega
    {
        $existente = $this->repository->findMarcacao($usuarioId, $entregaId);
        if ($existente === null || ! $existente->marcado) {
            throw new NotFoundException('Entrega não está no Acompanhamento Especial.');
        }

        $atualizado = $this->repository->updateMarcacao($existente->id, ['marcado' => false]);

        return $atualizado ?? $existente;
    }

    /**
     * @param list<string> $entregaIds
     * @return list<string>
     */
    public function marcacoes(string $usuarioId, array $entregaIds): array
    {
        return $this->repository->idsMarcados($usuarioId, $entregaIds);
    }

    /**
     * @return list<AcompanhamentoEspecialCategoriaDTO>
     */
    public function listarCategorias(string $usuarioId): array
    {
        return $this->mapCategorias($this->repository->listCategorias($usuarioId)->all());
    }

    public function criarCategoria(string $usuarioId, string $nome, ?string $entregaId): AcompanhamentoEspecialCategoria
    {
        $this->assertNomeCategoriaUnico($usuarioId, $nome);

        return DB::transaction(function () use ($usuarioId, $nome, $entregaId) {
            $categoria = $this->repository->createCategoria([
                'usuario_id' => $usuarioId,
                'nome' => $nome,
                'cor' => CategoriaCorPalette::proxima($this->repository->coresEmUso($usuarioId)),
            ]);

            if ($entregaId !== null) {
                $this->associarCategoria($usuarioId, $entregaId, $categoria->id);
            }

            return $categoria;
        });
    }

    public function renomearCategoria(string $usuarioId, string $categoriaId, string $nome): AcompanhamentoEspecialCategoria
    {
        $categoria = $this->repository->findCategoria($usuarioId, $categoriaId);
        if ($categoria === null) {
            throw new NotFoundException('Categoria de Acompanhamento não encontrada.');
        }
        $this->assertNomeCategoriaUnico($usuarioId, $nome, $categoriaId);

        $atualizado = $this->repository->updateCategoria($categoriaId, ['nome' => $nome]);

        return $atualizado ?? $categoria;
    }

    public function excluirCategoria(string $usuarioId, string $categoriaId): void
    {
        $categoria = $this->repository->findCategoria($usuarioId, $categoriaId);
        if ($categoria === null) {
            throw new NotFoundException('Categoria de Acompanhamento não encontrada.');
        }

        DB::transaction(function () use ($usuarioId, $categoriaId): void {
            $this->repository->dissociarCategoria($usuarioId, $categoriaId);
            $this->repository->deleteCategoria($categoriaId);
        });
    }

    public function associarCategoria(string $usuarioId, string $entregaId, ?string $categoriaId): AcompanhamentoEspecialEntrega
    {
        $marcacao = $this->repository->findMarcacao($usuarioId, $entregaId);
        if ($marcacao === null || ! $marcacao->marcado) {
            throw new NotFoundException('Entrega não está no Acompanhamento Especial.');
        }

        if ($categoriaId !== null) {
            $categoria = $this->repository->findCategoria($usuarioId, $categoriaId);
            if ($categoria === null) {
                throw new NotFoundException('Categoria de Acompanhamento não encontrada.');
            }
        }

        $atualizado = $this->repository->updateMarcacao($marcacao->id, ['categoria_id' => $categoriaId]);

        return $atualizado ?? $marcacao;
    }

    private function assertNomeCategoriaUnico(string $usuarioId, string $nome, ?string $excetoId = null): void
    {
        if ($this->repository->findCategoriaByNome($usuarioId, $nome, $excetoId) !== null) {
            throw new ValidateException(AcompanhamentoEspecialConstantes::MENSAGEM_CATEGORIA_DUPLICADA);
        }
    }

    /**
     * @param list<AcompanhamentoEspecialEntregaRowDTO> $entregas
     * @return array<string, UnidadeHierarquiaDTO>
     */
    private function carregarUnidades(array $entregas): array
    {
        $ids = [];
        foreach ($entregas as $entrega) {
            if ($entrega->unidade_id !== '') {
                $ids[$entrega->unidade_id] = true;
            }
            if ($entrega->unidadePaiId !== null) {
                $ids[$entrega->unidadePaiId] = true;
            }
            foreach (explode('/', $entrega->unidadePath) as $segmento) {
                if ($segmento !== '') {
                    $ids[$segmento] = true;
                }
            }
        }

        $map = [];
        $pendentes = array_keys($ids);
        $guard = 0;
        while ($pendentes !== [] && $guard < 8) {
            $guard++;
            $rows = $this->repository->listUnidadesHierarquia($pendentes);
            $pendentes = [];
            foreach ($rows as $row) {
                $id = (string) $row->id;
                $map[$id] = new UnidadeHierarquiaDTO(
                    id: $id,
                    nome: (string) $row->nome,
                    unidadePaiId: $row->unidade_pai_id !== null ? (string) $row->unidade_pai_id : null,
                    instituidora: ((int) $row->instituidora) === 1,
                    path: (string) ($row->path ?? ''),
                    sigla: (string) ($row->sigla ?? ''),
                );
                $pai = $map[$id]->unidadePaiId;
                if ($pai !== null && ! isset($map[$pai]) && ! isset($ids[$pai])) {
                    $ids[$pai] = true;
                    $pendentes[] = $pai;
                }
            }
        }

        foreach ($entregas as $entrega) {
            if ($entrega->unidade_id !== '' && ! isset($map[$entrega->unidade_id])) {
                $map[$entrega->unidade_id] = new UnidadeHierarquiaDTO(
                    id: $entrega->unidade_id,
                    nome: $entrega->unidadeNome !== '' ? $entrega->unidadeNome : $entrega->unidade_id,
                    unidadePaiId: $entrega->unidadePaiId,
                    instituidora: $entrega->unidadeInstituidora,
                    path: $entrega->unidadePath,
                    sigla: $entrega->unidadeSigla,
                );
            }
        }

        return $map;
    }

    /**
     * @param list<AcompanhamentoEspecialEntregaRowDTO> $entregas
     * @return list<AcompanhamentoEspecialFiltroUnidadeDTO>
     */
    private function filtrosUnidade(array $entregas): array
    {
        $unicas = [];
        foreach ($entregas as $entrega) {
            if ($entrega->unidade_id === '') {
                continue;
            }
            $unicas[$entrega->unidade_id] = $this->rotuloUnidade($entrega);
        }

        uasort($unicas, fn (string $a, string $b): int => strcasecmp($a, $b));

        $result = [];
        foreach ($unicas as $id => $nome) {
            $result[] = new AcompanhamentoEspecialFiltroUnidadeDTO((string) $id, $nome);
        }

        return $result;
    }

    private function rotuloUnidade(AcompanhamentoEspecialEntregaRowDTO $entrega): string
    {
        $sigla = trim($entrega->unidadeSigla);
        if ($sigla !== '') {
            return $sigla;
        }

        return $entrega->unidadeNome !== '' ? $entrega->unidadeNome : $entrega->unidade_id;
    }

    /**
     * @param list<AcompanhamentoEspecialCategoria> $categorias
     * @return list<AcompanhamentoEspecialCategoriaDTO>
     */
    private function mapCategorias(array $categorias): array
    {
        return array_map(
            fn (AcompanhamentoEspecialCategoria $c) => new AcompanhamentoEspecialCategoriaDTO(
                id: (string) $c->id,
                nome: (string) $c->nome,
                cor: (string) $c->cor,
            ),
            $categorias,
        );
    }

    /**
     * @param list<AcompanhamentoEspecialGrupoDTO> $grupos
     * @param list<array{0: string, 1: string}> $orderBy
     * @return list<AcompanhamentoEspecialGrupoDTO>
     */
    private function ordenarEntregasNosGrupos(array $grupos, array $orderBy): array
    {
        return array_map(function (AcompanhamentoEspecialGrupoDTO $grupo) use ($orderBy): AcompanhamentoEspecialGrupoDTO {
            return new AcompanhamentoEspecialGrupoDTO(
                id: $grupo->id,
                nome: $grupo->nome,
                tipo: $grupo->tipo,
                cor: $grupo->cor,
                entregas: $this->sorter->sort($grupo->entregas, $orderBy),
                children: $this->ordenarEntregasNosGrupos($grupo->children, $orderBy),
            );
        }, $grupos);
    }
}
