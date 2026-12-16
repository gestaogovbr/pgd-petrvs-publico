<?php

namespace Tests\Unit\Jobs;

use App\Jobs\Envio\ReenviarEnviosAntigosJob;
use App\Services\Envio\ReenviarEnviosAntigosService;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

describe('ReenviarEnviosAntigosJob', function () {
    it('delega o fluxo para o ReenviarEnviosAntigosService', function () {
        $service = Mockery::mock(ReenviarEnviosAntigosService::class);
        $service->shouldReceive('executar')->once()->with('tenant-uuid');

        $job = new ReenviarEnviosAntigosJob('tenant-uuid');
        $job->handle($service);
    });

    it('não executa quando o tenantId é nulo', function () {
        $service = Mockery::mock(ReenviarEnviosAntigosService::class);
        $service->shouldReceive('executar')->never();

        $job = new ReenviarEnviosAntigosJob(null);
        $job->handle($service);
    });

    it('expõe descrição para o agendamento', function () {
        expect(ReenviarEnviosAntigosJob::getDescricao())
            ->toBe('Reenviar envios sem sucesso há mais de 24 horas');
    });
});
