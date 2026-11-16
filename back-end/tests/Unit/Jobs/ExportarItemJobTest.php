<?php

namespace Tests\Unit\Jobs;

use App\Exceptions\TokenPgdException;
use App\Jobs\Envio\ExportarItemJob;
use App\Repository\Interfaces\EnvioRepositoryInterface;
use App\Services\API_PGD\PgdService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
    Cache::flush();
});

class ExportarItemJobFake extends ExportarItemJob
{
    public function __construct(
        string $tenantId = 'tenant-1',
        string $id = 'item-1',
        string $origem = '',
        int $execucoes = 1,
    ) {
        $this->timestamp = Carbon::now();
        $this->queue = 'pgd_queue';
        $this->connection = 'rabbitmq';
        $this->execucoes = $execucoes;

        $reflection = new \ReflectionClass(ExportarItemJob::class);
        foreach ([
            'tenantId' => $tenantId,
            'id' => $id,
            'origem' => $origem,
        ] as $property => $value) {
            $reflectionProperty = $reflection->getProperty($property);
            $reflectionProperty->setValue($this, $value);
        }
    }

    public function getRepository(): EnvioRepositoryInterface
    {
        return app(EnvioRepositoryInterface::class);
    }

    public function getResource($model): JsonResource
    {
        return Mockery::mock(JsonResource::class);
    }

    public function tag(): string
    {
        return 'Item fake';
    }

    public function enviar(JsonResource $resource): bool
    {
        return true;
    }

    protected function initializeTenantContext(): void
    {
    }
}

class ExportarItemJobTokenFailFake extends ExportarItemJobFake
{
    public function enviar(JsonResource $resource): bool
    {
        throw new TokenPgdException('Falha de token');
    }
}

describe('ExportarItemJob', function () {
    it('registra insucesso e reagenda quando o job expira por timeout', function () {
        Bus::fake();
        Log::shouldReceive('info')->withAnyArgs();
        Log::shouldReceive('error')->withAnyArgs();

        $model = Mockery::mock(Model::class);
        $model->shouldReceive('getAttribute')
            ->with('data_envio_api_pgd')
            ->andReturn(null);

        $repository = Mockery::mock(EnvioRepositoryInterface::class);
        $repository->shouldReceive('findById')
            ->twice()
            ->with('item-1')
            ->andReturn($model);
        $repository->shouldReceive('registrarInsucesso')
            ->once()
            ->with($model, Mockery::type('string'));

        app()->instance(EnvioRepositoryInterface::class, $repository);

        $job = new ExportarItemJobFake();
        $job->failed(new TimeoutExceededException('App\Jobs\Envio\ExportarItemJobFake has timed out.'));

        Bus::assertDispatched(ExportarItemJobFake::class, function (ExportarItemJobFake $dispatched) {
            return $dispatched->getExecucoes() === 2
                && $dispatched->reagendado === true
                && $dispatched->queue === 'pgd_queue_retry';
        });
    });

    it('não sobrescreve o log nem reagenda quando o timeout chega após sucesso desta tentativa', function () {
        Bus::fake();
        Log::shouldReceive('info')->never();
        Log::shouldReceive('error')->never();

        $model = Mockery::mock(Model::class);
        $model->shouldReceive('getAttribute')
            ->with('data_envio_api_pgd')
            ->andReturn(Carbon::now()->addSeconds(31));

        $repository = Mockery::mock(EnvioRepositoryInterface::class);
        $repository->shouldReceive('findById')
            ->once()
            ->with('item-1')
            ->andReturn($model);
        $repository->shouldReceive('registrarInsucesso')->never();

        app()->instance(EnvioRepositoryInterface::class, $repository);

        $job = new ExportarItemJobFake();
        $job->failed(new TimeoutExceededException('App\Jobs\Envio\ExportarItemJobFake has timed out.'));

        Bus::assertNothingDispatched();
    });

    it('registra insucesso e reagenda timeout quando o envio da API é de tentativa anterior', function () {
        Bus::fake();
        Log::shouldReceive('info')->withAnyArgs();
        Log::shouldReceive('error')->withAnyArgs();

        $model = Mockery::mock(Model::class);
        $model->shouldReceive('getAttribute')
            ->with('data_envio_api_pgd')
            ->andReturn(Carbon::now()->subMinutes(5));

        $repository = Mockery::mock(EnvioRepositoryInterface::class);
        $repository->shouldReceive('findById')
            ->twice()
            ->with('item-1')
            ->andReturn($model);
        $repository->shouldReceive('registrarInsucesso')
            ->once()
            ->with($model, Mockery::type('string'));

        app()->instance(EnvioRepositoryInterface::class, $repository);

        $job = new ExportarItemJobFake();
        $job->failed(new TimeoutExceededException('App\Jobs\Envio\ExportarItemJobFake has timed out.'));

        Bus::assertDispatched(ExportarItemJobFake::class, function (ExportarItemJobFake $dispatched) {
            return $dispatched->getExecucoes() === 2
                && $dispatched->reagendado === true
                && $dispatched->queue === 'pgd_queue_retry';
        });
    });

    it('reagenda quando a API está indisponível (circuit breaker)', function () {
        Bus::fake();
        Log::shouldReceive('info')->withAnyArgs();
        Log::shouldReceive('error')->withAnyArgs();

        Cache::put('api_down', true, 300);

        $model = Mockery::mock(Model::class);

        $repository = Mockery::mock(EnvioRepositoryInterface::class);
        $repository->shouldReceive('findById')
            ->twice()
            ->with('item-1')
            ->andReturn($model);
        $repository->shouldReceive('agendarEnvio')
            ->once()
            ->with($model, Mockery::type(Carbon::class));
        $repository->shouldReceive('registrarInsucesso')
            ->once()
            ->with($model, Mockery::type('string'));

        app()->instance(EnvioRepositoryInterface::class, $repository);

        $job = new ExportarItemJobFake();
        $job->handle(Mockery::mock(PgdService::class));

        Bus::assertDispatched(ExportarItemJobFake::class, function (ExportarItemJobFake $dispatched) {
            return $dispatched->getExecucoes() === 2
                && $dispatched->reagendado === true
                && $dispatched->queue === 'pgd_queue_retry';
        });
    });

    it('ativa circuit breaker e reagenda em TokenPgdException', function () {
        Bus::fake();
        Log::shouldReceive('info')->withAnyArgs();
        Log::shouldReceive('error')->withAnyArgs();

        $model = Mockery::mock(Model::class);
        $model->shouldReceive('getAttribute')
            ->with('data_agendamento_envio')
            ->andReturn(Carbon::now()->subSecond());

        $repository = Mockery::mock(EnvioRepositoryInterface::class);
        $repository->shouldReceive('findById')
            ->twice()
            ->with('item-1')
            ->andReturn($model);
        $repository->shouldReceive('agendarEnvio')
            ->once()
            ->with($model, Mockery::type(Carbon::class));
        $repository->shouldReceive('findOneParaEnvio')
            ->once()
            ->with('item-1')
            ->andReturn($model);
        $repository->shouldReceive('garantirCodUnidadeAutorizadora')
            ->once()
            ->with($model, 'tenant-1');
        $repository->shouldReceive('registrarTentativa')
            ->once()
            ->with($model);
        $repository->shouldReceive('registrarInsucesso')
            ->once()
            ->with($model, 'Falha de token');

        app()->instance(EnvioRepositoryInterface::class, $repository);

        $job = new ExportarItemJobTokenFailFake();
        $job->handle(Mockery::mock(PgdService::class));

        expect(Cache::get('api_down'))->toBeTrue();

        Bus::assertDispatched(ExportarItemJobTokenFailFake::class, function (ExportarItemJobTokenFailFake $dispatched) {
            return $dispatched->getExecucoes() === 2
                && $dispatched->reagendado === true
                && $dispatched->queue === 'pgd_queue_retry';
        });
    });

    it('não reagenda quando já atingiu o limite de 10 execuções', function () {
        Bus::fake();
        Log::shouldReceive('info')->withAnyArgs();
        Log::shouldReceive('error')->withAnyArgs();

        $model = Mockery::mock(Model::class);
        $model->shouldReceive('getAttribute')
            ->with('data_envio_api_pgd')
            ->andReturn(null);

        $repository = Mockery::mock(EnvioRepositoryInterface::class);
        $repository->shouldReceive('findById')
            ->twice()
            ->with('item-1')
            ->andReturn($model);
        $repository->shouldReceive('registrarInsucesso')
            ->once()
            ->with($model, Mockery::type('string'));

        app()->instance(EnvioRepositoryInterface::class, $repository);

        $job = new ExportarItemJobFake(execucoes: 10);
        $job->failed(new TimeoutExceededException('App\Jobs\Envio\ExportarItemJobFake has timed out.'));

        Bus::assertNothingDispatched();
    });
});
