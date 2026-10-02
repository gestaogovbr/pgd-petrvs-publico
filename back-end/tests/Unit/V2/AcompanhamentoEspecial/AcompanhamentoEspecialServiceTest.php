<?php

use App\Exceptions\ValidateException;
use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\AcompanhamentoEspecialRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;
use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialService;
use App\V2\AcompanhamentoEspecial\Support\AcompanhamentoEspecialAcessoResolver;
use App\V2\AcompanhamentoEspecial\Support\CategoriaAgrupamentoAssembler;
use App\V2\AcompanhamentoEspecial\Support\EntregaRowSorter;
use App\V2\AcompanhamentoEspecial\Support\UnidadeAgrupamentoAssembler;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function criarServiceAcompanhamento(
    ?AcompanhamentoEspecialRepository $repo = null,
    ?PlanoEntregaEntregaReadRepositoryContract $entregaRead = null,
): array {
    $repo = $repo ?? Mockery::mock(AcompanhamentoEspecialRepository::class);
    $entregaRead = $entregaRead ?? Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
    $acesso = Mockery::mock(AcompanhamentoEspecialAcessoResolver::class);

    $service = new AcompanhamentoEspecialService(
        $repo,
        $acesso,
        new UnidadeAgrupamentoAssembler(),
        new CategoriaAgrupamentoAssembler(),
        new EntregaRowSorter(),
        $entregaRead,
    );

    return [$service, $repo, $entregaRead, $acesso];
}

describe('AcompanhamentoEspecialService::marcar', function () {
    it('reaplica a marcação preservando a categoria anterior', function () {
        [$service, $repo, $entregaRead] = criarServiceAcompanhamento();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class);
        $entregaRead->shouldReceive('findById')->with('ent-1')->andReturn($entrega);

        $marcacao = Mockery::mock(AcompanhamentoEspecialEntrega::class)->makePartial();
        $marcacao->id = 'marc-1';
        $marcacao->marcado = false;
        $marcacao->categoria_id = 'cat-1';

        $repo->shouldReceive('findMarcacao')->with('user-1', 'ent-1')->andReturn($marcacao);
        $repo->shouldReceive('updateMarcacao')->with('marc-1', ['marcado' => true])->andReturn($marcacao);

        $result = $service->marcar('user-1', 'ent-1');

        expect($result->categoria_id)->toBe('cat-1');
    });
});

describe('AcompanhamentoEspecialService::desmarcar', function () {
    it('apenas desmarca, sem alterar a categoria', function () {
        [$service, $repo] = criarServiceAcompanhamento();

        $marcacao = Mockery::mock(AcompanhamentoEspecialEntrega::class)->makePartial();
        $marcacao->id = 'marc-1';
        $marcacao->marcado = true;
        $marcacao->categoria_id = 'cat-1';

        $repo->shouldReceive('findMarcacao')->with('user-1', 'ent-1')->andReturn($marcacao);
        $repo->shouldReceive('updateMarcacao')->with('marc-1', Mockery::on(function (array $attrs) {
            return ($attrs['marcado'] ?? null) === false && ! array_key_exists('categoria_id', $attrs);
        }))->andReturn($marcacao);

        $service->desmarcar('user-1', 'ent-1');
        expect(true)->toBeTrue();
    });
});

describe('AcompanhamentoEspecialService::criarCategoria', function () {
    it('rejeita nome duplicado para o mesmo usuário', function () {
        [$service, $repo] = criarServiceAcompanhamento();

        $existente = Mockery::mock(AcompanhamentoEspecialCategoria::class);
        $repo->shouldReceive('findCategoriaByNome')->with('user-1', 'Prioridade', null)->andReturn($existente);

        $service->criarCategoria('user-1', 'Prioridade', null);
    })->throws(ValidateException::class, AcompanhamentoEspecialConstantes::MENSAGEM_CATEGORIA_DUPLICADA);

    it('cria categoria, associa à entrega e atribui cor', function () {
        [$service, $repo] = criarServiceAcompanhamento();

        $repo->shouldReceive('findCategoriaByNome')->with('user-1', 'Nova', null)->andReturn(null);
        $repo->shouldReceive('coresEmUso')->with('user-1')->andReturn([]);

        $categoria = Mockery::mock(AcompanhamentoEspecialCategoria::class)->makePartial();
        $categoria->id = 'cat-nova';
        $categoria->nome = 'Nova';
        $categoria->cor = '#2563EB';

        $repo->shouldReceive('createCategoria')->with(Mockery::on(function (array $attrs) {
            return $attrs['usuario_id'] === 'user-1'
                && $attrs['nome'] === 'Nova'
                && $attrs['cor'] === '#2563EB';
        }))->andReturn($categoria);

        $marcacao = Mockery::mock(AcompanhamentoEspecialEntrega::class)->makePartial();
        $marcacao->id = 'marc-1';
        $marcacao->marcado = true;

        $repo->shouldReceive('findMarcacao')->with('user-1', 'ent-1')->andReturn($marcacao);
        $repo->shouldReceive('findCategoria')->with('user-1', 'cat-nova')->andReturn($categoria);
        $repo->shouldReceive('updateMarcacao')->with('marc-1', ['categoria_id' => 'cat-nova'])->andReturn($marcacao);

        DB::shouldReceive('transaction')->once()->andReturnUsing(fn ($callback) => $callback());

        $result = $service->criarCategoria('user-1', 'Nova', 'ent-1');
        expect($result->id)->toBe('cat-nova');
    });
});
