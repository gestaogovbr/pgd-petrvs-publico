<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Repository\PlanoEntregaEntregaRegistroExecucaoRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoStoreDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\CalculadoraRegistrosExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\PlanoEntregaEntregaRegistroExecucaoService;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoStatusPolicy;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoValidator;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators\RegistroExecucaoValorValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;
use App\Enums\EntregaSituacao;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Exceptions\ValidateException;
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
    $this->registroRepository = Mockery::mock(PlanoEntregaEntregaRegistroExecucaoRepository::class);

    $statusPolicy = new RegistroExecucaoStatusPolicy(new PlanoEntregaStatusPolicy());

    $this->service = new PlanoEntregaEntregaRegistroExecucaoService(
        $this->authorizationValidator,
        $statusPolicy,
        $this->entregaRepository,
        $this->registroRepository,
        new CalculadoraRegistrosExecucao(),
        new RegistroExecucaoValidator($statusPolicy, new RegistroExecucaoValorValidator(), new CalculadoraRegistrosExecucao()),
    );

    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
    Auth::shouldReceive('id')->andReturn('usuario-1')->byDefault();
});

afterEach(fn () => Mockery::close());

function mockPlanoAtivo(string $status = 'ATIVO'): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->status = $status;

    return $plano;
}

function mockEntregaV2(bool $finalizada = false): PlanoEntregaEntrega
{
    $e = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $e->id = 'e-1';
    $e->situacao = $finalizada ? EntregaSituacao::FINALIZADA : EntregaSituacao::EM_ANDAMENTO;
    $e->data_inicio = Carbon::parse('2026-01-01');
    $e->data_fim = Carbon::parse('2026-12-31');
    $e->meta = ['quantitativo' => 200.0];

    $catalogo = Mockery::mock(Entrega::class)->makePartial();
    $catalogo->tipo_indicador = 'QUANTIDADE';
    $e->setRelation('entrega', $catalogo);

    return $e;
}

function mockRegistroV2(string $id, string $periodoFim, float $realizado, float $acumulado, ?string $detalhe = null): PlanoEntregaEntregaRegistroExecucao
{
    $r = Mockery::mock(PlanoEntregaEntregaRegistroExecucao::class)->makePartial();
    $r->id = $id;
    $r->periodo_inicio = Carbon::parse($periodoFim)->subDays(9)->startOfDay();
    $r->periodo_fim = Carbon::parse($periodoFim)->startOfDay();
    $r->realizado_periodo = $realizado;
    $r->acumulado = $acumulado;
    $r->detalhamento = $detalhe;
    $r->created_at = Carbon::parse($periodoFim . ' 10:00:00');

    return $r;
}

function dtoStore(float $realizado, string $inicio, string $fim, ?string $detalhamento = null): RegistroExecucaoStoreDTO
{
    return new RegistroExecucaoStoreDTO(
        planoEntregaId: 'pe-1',
        entregaId: 'e-1',
        periodoInicio: $inicio,
        periodoFim: $fim,
        realizadoPeriodo: $realizado,
        acumulado: null,
        detalhamento: $detalhamento,
    );
}

describe('RegistroExecucaoService v2::validarStatus', function () {
    test('bloqueia inclusão quando o Plano não está Em Execução (ATIVO)', function () {
        $entrega = mockEntregaV2();
        $plano = mockPlanoAtivo('INCLUIDO');
        $this->authorizationValidator->shouldReceive('validar')->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao');

        $this->service->store(dtoStore(10.0, '2026-02-01', '2026-02-10'));
    })->throws(ValidateException::class, 'Em Execução');

    test('bloqueia inclusão em Entrega Finalizada', function () {
        $entrega = mockEntregaV2(finalizada: true);
        $plano = mockPlanoAtivo();
        $this->authorizationValidator->shouldReceive('validar')->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao');

        $this->service->store(dtoStore(10.0, '2026-02-01', '2026-02-10'));
    })->throws(ValidateException::class, 'Finalizada');
});

describe('RegistroExecucaoService v2::store', function () {
    test('inclui o registro, recalcula os acumulados e sincroniza a Entrega com o acumulado do último', function () {
        $entrega = mockEntregaV2();
        $plano = mockPlanoAtivo();
        $this->authorizationValidator->shouldReceive('validar')->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao');

        $existente = mockRegistroV2('r1', '2026-02-10', 50.0, 50.0);
        $criado = mockRegistroV2('r2', '2026-03-10', 30.0, 80.0);
        $this->registroRepository->shouldReceive('findByEntregaId')->twice()->andReturn(new Collection([$existente]));

        $this->entregaRepository->shouldReceive('findByIdForUpdate')->andReturn($entrega);

        $this->registroRepository->shouldReceive('create')->once()->withArgs(function (array $attrs) {
            return $attrs['plano_entrega_entrega_id'] === 'e-1'
                && $attrs['usuario_id'] === 'usuario-1'
                && $attrs['periodo_fim'] === '2026-03-10'
                && (float) $attrs['realizado_periodo'] === 30.0
                && (float) $attrs['acumulado'] === 80.0;
        })->andReturn($criado);

        $this->registroRepository->shouldReceive('updateAcumuladosEmLote')->once()->with(['r1' => '50']);

        $this->entregaRepository->shouldReceive('update')->once()
            ->with('e-1', ['realizado' => ['quantitativo' => 80.0]])->andReturn($entrega);

        $this->service->store(dtoStore(30.0, '2026-03-01', '2026-03-10'));
    });

    test('inclui por acumulado: realizado do período é derivado', function () {
        $entrega = mockEntregaV2();
        $plano = mockPlanoAtivo();
        $this->authorizationValidator->shouldReceive('validar')->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao');

        $existente = mockRegistroV2('r1', '2026-02-10', 50.0, 50.0);
        $this->registroRepository->shouldReceive('findByEntregaId')
            ->andReturn(new Collection([$existente]));

        $this->entregaRepository->shouldReceive('findByIdForUpdate')->andReturn($entrega);

        $criado = mockRegistroV2('r2', '2026-03-10', 50.0, 100.0);
        $this->registroRepository->shouldReceive('create')->once()->withArgs(function (array $attrs) {
            return (float) $attrs['realizado_periodo'] === 50.0 && (float) $attrs['acumulado'] === 100.0;
        })->andReturn($criado);

        $this->registroRepository->shouldReceive('updateAcumuladosEmLote')->once();
        $this->entregaRepository->shouldReceive('update')->once()->andReturn($entrega);

        $dto = new RegistroExecucaoStoreDTO(
            planoEntregaId: 'pe-1',
            entregaId: 'e-1',
            periodoInicio: '2026-03-01',
            periodoFim: '2026-03-10',
            realizadoPeriodo: null,
            acumulado: 100.0,
            detalhamento: null,
        );

        $this->service->store($dto);
    });

    test('bloqueia período com sobreposição de registros existentes', function () {
        $entrega = mockEntregaV2();
        $plano = mockPlanoAtivo();
        $this->authorizationValidator->shouldReceive('validar')->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao');

        $existente = mockRegistroV2('r1', '2026-02-10', 50.0, 50.0);
        $this->entregaRepository->shouldReceive('findByIdForUpdate')->andReturn($entrega);
        $this->registroRepository->shouldReceive('findByEntregaId')
            ->andReturn(new Collection([$existente]));

        $this->service->store(dtoStore(10.0, '2026-02-05', '2026-02-20'));
    })->throws(ValidateException::class, 'Já existe registro cadastrado');
});

describe('RegistroExecucaoService v2::update', function () {
    test('edita o detalhamento e mantém o realizado do período', function () {
        $entrega = mockEntregaV2();
        $plano = mockPlanoAtivo();
        $this->authorizationValidator->shouldReceive('validar')->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao');

        $registro = mockRegistroV2('r1', '2026-02-10', 50.0, 50.0);
        $this->registroRepository->shouldReceive('findByIdAndEntrega')->with('r1', 'e-1')->andReturn($registro);
        $this->entregaRepository->shouldReceive('findByIdForUpdate')->andReturn($entrega);
        $this->registroRepository->shouldReceive('findByEntregaId')->andReturn(new Collection([$registro]));
        $this->registroRepository->shouldReceive('update')->once()->with('r1', Mockery::on(function (array $attrs) {
            return $attrs['detalhamento'] === 'editado' && (float) $attrs['realizado_periodo'] === 50.0;
        }));
        $this->entregaRepository->shouldReceive('update')->once()->andReturn($entrega);

        $dto = new RegistroExecucaoUpdateDTO(
            planoEntregaId: 'pe-1',
            entregaId: 'e-1',
            registroId: 'r1',
            periodoInicio: '2026-02-01',
            periodoFim: '2026-02-10',
            realizadoPeriodo: 50.0,
            acumulado: null,
            detalhamento: 'editado',
        );

        $this->service->update($dto);
    });

    test('lança NotFoundException para registro inexistente', function () {
        $entrega = mockEntregaV2();
        $plano = mockPlanoAtivo();
        $this->authorizationValidator->shouldReceive('validar')->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlanoComTipoIndicador')->andReturn($entrega);
        $this->authorizationValidator->shouldReceive('autorizarRegistroExecucao');
        $this->registroRepository->shouldReceive('findByIdAndEntrega')->andReturn(null);

        $dto = new RegistroExecucaoUpdateDTO(
            planoEntregaId: 'pe-1',
            entregaId: 'e-1',
            registroId: 'r99',
            periodoInicio: '2026-02-01',
            periodoFim: '2026-02-10',
            realizadoPeriodo: 50.0,
            acumulado: null,
            detalhamento: 'x',
        );

        $this->service->update($dto);
    })->throws(\App\Exceptions\NotFoundException::class);
});
