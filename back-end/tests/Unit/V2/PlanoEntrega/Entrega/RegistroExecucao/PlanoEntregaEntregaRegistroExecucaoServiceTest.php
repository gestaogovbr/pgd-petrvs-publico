<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Enums\EntregaSituacao;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\Repository\PlanoEntregaEntregaProgressoRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoStoreDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\PlanoEntregaEntregaRegistroExecucaoService;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoPolicy;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoStoreValidator;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoUpdateValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->authorizationValidator = Mockery::mock(PlanoEntregaEntregaAuthorizationValidator::class);
    $this->entregaRepository = Mockery::mock(PlanoEntregaEntregaRepository::class);
    $this->progressoRepository = Mockery::mock(PlanoEntregaEntregaProgressoRepository::class);

    $this->service = new PlanoEntregaEntregaRegistroExecucaoService(
        $this->authorizationValidator,
        new RegistroExecucaoStoreValidator(new RegistroExecucaoPolicy()),
        new RegistroExecucaoUpdateValidator(new RegistroExecucaoPolicy()),
        new RegistroExecucaoPolicy(),
        $this->entregaRepository,
        $this->progressoRepository,
    );

    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
    Auth::shouldReceive('id')->andReturn('usuario-1')->byDefault();
});

afterEach(fn () => Mockery::close());

function mockEntrega(bool $repeticaoAtiva = false, EntregaSituacao $situacao = EntregaSituacao::EM_ANDAMENTO): PlanoEntregaEntrega
{
    $e = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $e->id = 'e-1';
    $e->repeticao_ativa = $repeticaoAtiva;
    $e->situacao = $situacao;
    $e->meta = ['quantitativo' => 200.0];

    $catalogo = Mockery::mock(Entrega::class)->makePartial();
    $catalogo->tipo_indicador = 'QUANTIDADE';
    $e->setRelation('entrega', $catalogo);

    return $e;
}

function mockProgresso(string $id, string $ref, float $valor, string $createdAt, ?string $detalhe = null): PlanoEntregaEntregaProgresso
{
    $r = Mockery::mock(PlanoEntregaEntregaProgresso::class)->makePartial();
    $r->id = $id;
    $r->data_progresso = $ref;
    $r->realizado = ['quantitativo' => $valor];
    $r->registro_execucao = $detalhe;
    $r->created_at = Carbon::parse($createdAt);

    return $r;
}

/** @param array<int, PlanoEntregaEntregaProgresso> $items */
function colecao(array $items): Collection
{
    return new Collection($items);
}

describe('RegistroExecucaoService::store', function () {
    test('cria o registro e sincroniza a Entrega com o valor mais recente (RN32/RN35)', function () {
        $entrega = mockEntrega();
        $plano = Mockery::mock(PlanoEntrega::class);
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->with('e-1', 'pe-1')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao')->once();

        // 1ª chamada: validação (sem registros); 2ª: dentro do create; 3ª: sincronização
        $novo = mockProgresso('r1', '2026-09-05', 30.0, '2026-09-05 10:00:00');
        $this->progressoRepository->shouldReceive('findByEntregaId')
            ->andReturn(colecao([]), colecao([$novo]));

        $this->progressoRepository->shouldReceive('create')->once()->withArgs(function (array $attrs) {
            return $attrs['plano_entrega_entrega_id'] === 'e-1'
                && $attrs['usuario_id'] === 'usuario-1'
                && $attrs['data_progresso'] === '2026-09-05'
                && $attrs['realizado'] === ['quantitativo' => 30.0]
                && $attrs['registro_execucao'] === 'feito';
        })->andReturn($novo);

        $this->entregaRepository->shouldReceive('update')->once()
            ->with('e-1', ['realizado' => ['quantitativo' => 30.0]])->andReturn($entrega);

        $dto = RegistroExecucaoStoreDTO::fromArray(
            ['valor_atingido' => 30, 'data_referencia' => '2026-09-05', 'detalhamento' => 'feito'],
            'pe-1',
            'e-1',
        );

        $this->service->store($dto);
    });

    test('persiste o valor informado; detalhamento é opcional (RN14)', function () {
        $entrega = mockEntrega();
        $plano = Mockery::mock(PlanoEntrega::class);
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao')->once();

        $existente = mockProgresso('r1', '2026-09-01', 50.0, '2026-09-01 09:00:00');
        $criado = mockProgresso('r2', '2026-09-05', 60.0, '2026-09-05 09:00:00');
        $this->progressoRepository->shouldReceive('findByEntregaId')
            ->andReturn(colecao([$existente]), colecao([$existente, $criado]));

        $this->progressoRepository->shouldReceive('create')->once()->withArgs(function (array $attrs) {
            return $attrs['realizado'] === ['quantitativo' => 60.0]
                && $attrs['registro_execucao'] === null; // sem detalhamento
        })->andReturn($criado);

        $this->entregaRepository->shouldReceive('update')->once();

        $dto = RegistroExecucaoStoreDTO::fromArray(['valor_atingido' => 60, 'data_referencia' => '2026-09-05'], 'pe-1', 'e-1');

        $this->service->store($dto);
    });
});

describe('RegistroExecucaoService::historico', function () {
    test('monta a timeline com alcance por registro e flag do último editável (RN40/RN46)', function () {
        $entrega = mockEntrega();
        $plano = Mockery::mock(PlanoEntrega::class);
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('podeGerirRegistroExecucao')->andReturn(true);

        $r1 = mockProgresso('r1', '2026-09-01', 50.0, '2026-09-01 09:00:00', 'inicial');
        $r2 = mockProgresso('r2', '2026-09-10', 100.0, '2026-09-10 09:00:00', null);
        $this->progressoRepository->shouldReceive('findByEntregaId')->andReturn(colecao([$r2, $r1]));

        $linhas = $this->service->historico('pe-1', 'e-1');

        expect($linhas)->toHaveCount(2)
            ->and($linhas[0]['id'])->toBe('r2')
            ->and($linhas[0]['valor_atingido'])->toBe(100.0)
            ->and($linhas[0]['detalhamento'])->toBe('')
            ->and($linhas[0]['pode_editar_valor'])->toBeTrue()    // r2 é o último por created_at
            ->and($linhas[1]['id'])->toBe('r1')
            ->and($linhas[1]['valor_atingido'])->toBe(50.0)
            ->and($linhas[1]['pode_editar_valor'])->toBeFalse()
            ->and($linhas[1]['pode_editar_detalhamento'])->toBeTrue();
    });
});
