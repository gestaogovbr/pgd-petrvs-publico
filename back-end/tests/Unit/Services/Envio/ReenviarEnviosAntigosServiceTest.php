<?php

namespace Tests\Unit\Services\Envio;

use App\Repository\PlanoEntregaRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\Repository\UsuarioRepository;
use App\Services\Envio\ReenviarEnviosAntigosService;
use App\Services\TenantService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
    Carbon::setTestNow();
});

describe('ReenviarEnviosAntigosService', function () {
    it('consulta participantes, PE e PT com corte de 24 horas', function () {
        Carbon::setTestNow('2026-11-16 12:00:00');
        Log::shouldReceive('info')->withAnyArgs();

        $usuarioRepo = Mockery::mock(UsuarioRepository::class);
        $usuarioRepo->shouldReceive('chunkEnviosSemSucessoHaMaisDe')
            ->once()
            ->withArgs(function (Carbon $antesDe, int $size, callable $callback): bool {
                expect($antesDe->toDateTimeString())->toBe('2026-11-15 12:00:00');
                expect($size)->toBe(ReenviarEnviosAntigosService::CHUNK_SIZE);
                $callback(collect([]));

                return true;
            });

        $peRepo = Mockery::mock(PlanoEntregaRepository::class);
        $peRepo->shouldReceive('chunkEnviosSemSucessoHaMaisDe')
            ->once()
            ->withArgs(function (Carbon $antesDe, int $size, callable $callback): bool {
                expect($antesDe->toDateTimeString())->toBe('2026-11-15 12:00:00');
                $callback(collect([]));

                return true;
            });

        $ptRepo = Mockery::mock(PlanoTrabalhoRepository::class);
        $ptRepo->shouldReceive('chunkEnviosSemSucessoHaMaisDe')
            ->once()
            ->withArgs(function (Carbon $antesDe, int $size, callable $callback): bool {
                expect($antesDe->toDateTimeString())->toBe('2026-11-15 12:00:00');
                $callback(collect([]));

                return true;
            });

        $tenantService = Mockery::mock(TenantService::class);

        $service = new ReenviarEnviosAntigosService(
            $ptRepo,
            $peRepo,
            $usuarioRepo,
            $tenantService,
        );

        $service->executarNoTenant('tenant-1');
    });

    it('ignora registros cujo findById retorna null', function () {
        Carbon::setTestNow('2026-11-16 12:00:00');
        Log::shouldReceive('info')->withAnyArgs();

        $usuarioRepo = Mockery::mock(UsuarioRepository::class);
        $usuarioRepo->shouldReceive('chunkEnviosSemSucessoHaMaisDe')
            ->once()
            ->andReturnUsing(function (Carbon $antesDe, int $size, callable $callback): void {
                $callback(collect([(object) ['id' => 'usuario-inexistente']]));
            });
        $usuarioRepo->shouldReceive('findById')->once()->with('usuario-inexistente')->andReturn(null);

        $peRepo = Mockery::mock(PlanoEntregaRepository::class);
        $peRepo->shouldReceive('chunkEnviosSemSucessoHaMaisDe')
            ->once()
            ->andReturnUsing(function (Carbon $antesDe, int $size, callable $callback): void {
                $callback(collect([(object) ['id' => 'pe-inexistente']]));
            });
        $peRepo->shouldReceive('findById')->once()->with('pe-inexistente')->andReturn(null);

        $ptRepo = Mockery::mock(PlanoTrabalhoRepository::class);
        $ptRepo->shouldReceive('chunkEnviosSemSucessoHaMaisDe')
            ->once()
            ->andReturnUsing(function (Carbon $antesDe, int $size, callable $callback): void {
                $callback(collect([(object) ['id' => 'pt-inexistente']]));
            });
        $ptRepo->shouldReceive('findById')->once()->with('pt-inexistente')->andReturn(null);

        $tenantService = Mockery::mock(TenantService::class);

        $service = new ReenviarEnviosAntigosService(
            $ptRepo,
            $peRepo,
            $usuarioRepo,
            $tenantService,
        );

        $service->executarNoTenant('tenant-1');
    });

    it('executar inicializa o tenant via TenantService', function () {
        $tenantService = Mockery::mock(TenantService::class);
        $tenantService->shouldReceive('runInTenant')
            ->once()
            ->withArgs(function (string $tenantId, callable $callback): bool {
                expect($tenantId)->toBe('tenant-1');

                return true;
            });

        $service = new ReenviarEnviosAntigosService(
            Mockery::mock(PlanoTrabalhoRepository::class),
            Mockery::mock(PlanoEntregaRepository::class),
            Mockery::mock(UsuarioRepository::class),
            $tenantService,
        );

        $service->executar('tenant-1');
    });
});
