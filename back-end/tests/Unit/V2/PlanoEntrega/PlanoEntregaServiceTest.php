<?php

use App\V2\PlanoEntrega\PlanoEntregaService;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaIndexValidator;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->planoEntregaRepository = Mockery::mock(PlanoEntregaRepository::class);
    $this->unidadeRepository = Mockery::mock(UnidadeRepository::class);
    $this->indexValidator = Mockery::mock(PlanoEntregaIndexValidator::class);

    $this->service = new PlanoEntregaService(
        $this->planoEntregaRepository,
        $this->unidadeRepository,
        $this->indexValidator,
    );
});

afterEach(function () {
    Mockery::close();
});

describe('PlanoEntregaService::index - dados gerenciais (RN27-34)', function () {

    test('enriquece itens paginados com participantes, planos de trabalho e esforço total', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        $filtro = new PlanoEntregaIndexDTO(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: false,
            numero: null,
            nome: null,
            status: null,
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtro);

        $plano1 = (object) ['id' => 'pe-1', 'nome' => 'Plano A'];
        $plano2 = (object) ['id' => 'pe-2', 'nome' => 'Plano B'];

        $paginator = new LengthAwarePaginator([$plano1, $plano2], 2, 15, 1);

        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->andReturn($paginator);

        $this->planoEntregaRepository
            ->shouldReceive('participantesPorPlanosEntrega')
            ->once()
            ->with(['pe-1', 'pe-2'])
            ->andReturn([
                'pe-1' => ['propria_unidade' => 10, 'outras_unidades' => 3],
                'pe-2' => ['propria_unidade' => 5, 'outras_unidades' => 0],
            ]);

        $this->planoEntregaRepository
            ->shouldReceive('planosTrabalhoCountPorPlanosEntrega')
            ->once()
            ->with(['pe-1', 'pe-2'])
            ->andReturn(['pe-1' => 12, 'pe-2' => 6]);

        $this->planoEntregaRepository
            ->shouldReceive('esforcoTotalPorPlanosEntrega')
            ->once()
            ->with(['pe-1', 'pe-2'])
            ->andReturn(['pe-1' => 120.5, 'pe-2' => 80.0]);

        $result = $this->service->index([
            'filters' => ['unidade_id' => 'unidade-1'],
        ]);

        $items = $result->items();
        expect($items[0]->participantes_propria_unidade)->toBe(10)
            ->and($items[0]->participantes_outras_unidades)->toBe(3)
            ->and($items[0]->planos_trabalho_count)->toBe(12)
            ->and($items[0]->esforco_total)->toBe(120.5)
            ->and($items[1]->participantes_propria_unidade)->toBe(5)
            ->and($items[1]->participantes_outras_unidades)->toBe(0)
            ->and($items[1]->planos_trabalho_count)->toBe(6)
            ->and($items[1]->esforco_total)->toBe(80.0);
    });

    test('atribui valores padrão para PEs sem dados gerenciais', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        $filtro = new PlanoEntregaIndexDTO(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: false,
            numero: null,
            nome: null,
            status: null,
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtro);

        $plano1 = (object) ['id' => 'pe-1', 'nome' => 'Plano A'];
        $paginator = new LengthAwarePaginator([$plano1], 1, 15, 1);

        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->andReturn($paginator);

        $this->planoEntregaRepository
            ->shouldReceive('participantesPorPlanosEntrega')
            ->once()
            ->andReturn([]);

        $this->planoEntregaRepository
            ->shouldReceive('planosTrabalhoCountPorPlanosEntrega')
            ->once()
            ->andReturn([]);

        $this->planoEntregaRepository
            ->shouldReceive('esforcoTotalPorPlanosEntrega')
            ->once()
            ->andReturn([]);

        $result = $this->service->index([
            'filters' => ['unidade_id' => 'unidade-1'],
        ]);

        $item = $result->items()[0];
        expect($item->participantes_propria_unidade)->toBe(0)
            ->and($item->participantes_outras_unidades)->toBe(0)
            ->and($item->planos_trabalho_count)->toBe(0)
            ->and($item->esforco_total)->toBe(0.0);
    });

    test('não chama métodos gerenciais quando paginação está vazia', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        $filtro = new PlanoEntregaIndexDTO(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: false,
            numero: null,
            nome: null,
            status: null,
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtro);

        $paginator = new LengthAwarePaginator([], 0, 15, 1);

        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->andReturn($paginator);

        $this->planoEntregaRepository->shouldNotReceive('participantesPorPlanosEntrega');
        $this->planoEntregaRepository->shouldNotReceive('planosTrabalhoCountPorPlanosEntrega');
        $this->planoEntregaRepository->shouldNotReceive('esforcoTotalPorPlanosEntrega');

        $result = $this->service->index([
            'filters' => ['unidade_id' => 'unidade-1'],
        ]);

        expect($result->items())->toBeEmpty();
    });
});

describe('PlanoEntregaService::buscarPorUnidade', function () {

    test('delega ao repository com DTO e retorna collection', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray(['unidade_id' => 'unidade-1']);

        $collection = new Collection([
            (object) ['id' => 'pe-1', 'nome' => 'Plano A', 'numero' => 1, 'status' => 'ATIVO'],
        ]);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with($dto->unidadeId, null, null)
            ->andReturn($collection);

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toBe($collection)
            ->and($result)->toHaveCount(1);
    });

    test('retorna collection vazia quando unidade não tem planos', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray(['unidade_id' => 'unidade-sem-plano']);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with($dto->unidadeId, null, null)
            ->andReturn(new Collection());

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toBeInstanceOf(Collection::class)
            ->and($result)->toHaveCount(0);
    });

    test('retorna múltiplos planos da unidade', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray(['unidade_id' => 'unidade-1']);

        $collection = new Collection([
            (object) ['id' => 'pe-1', 'nome' => 'Plano A'],
            (object) ['id' => 'pe-2', 'nome' => 'Plano B'],
            (object) ['id' => 'pe-3', 'nome' => 'Plano C'],
        ]);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with($dto->unidadeId, null, null)
            ->andReturn($collection);

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toHaveCount(3);
    });

    test('passa datas de interseção ao repository (RN31/RN32)', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray([
            'unidade_id' => 'unidade-1',
            'data_inicio' => '2024-03-01',
            'data_fim' => '2024-06-30',
        ]);

        $collection = new Collection([
            (object) ['id' => 'pe-1', 'nome' => 'Plano A'],
        ]);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with('unidade-1', '2024-03-01', '2024-06-30')
            ->andReturn($collection);

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toHaveCount(1);
    });
});
