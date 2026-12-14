<?php

use App\Services\PlanoTrabalhoService;
use Tests\TestCase;

uses(TestCase::class);

function makeProgramaV1(string $periodicidade, int $valor): object
{
    return new class($periodicidade, $valor) {
        public function __construct(
            public string $periodicidade_consolidacao,
            public int $periodicidade_valor,
        ) {}
    };
}

beforeEach(function () {
    $this->service = $this->app->make(PlanoTrabalhoService::class);
});

describe('PlanoTrabalhoService::proxDataConsolidacao — S128 (switch sem fall-through)', function () {

    test('MENSAL avança para o próximo mês no dia da periodicidade', function () {
        // dia 05 < valor 20 → incMonth=0+0=0? dia >= valor? 5 < 20 → sem ++ → próximo mês
        $data = $this->service->proxDataConsolidacao('2026-05-05', makeProgramaV1('MENSAL', 20));
        expect($data)->toBe('2026-05-20');
    });

    test('BIMESTRAL avança 1 mês quando dia >= valor (era correto e continua)', function () {
        // 31 >= 31 → incMonth = 1+1 = 2 → julho; dias no mês de julho = 31, min(31,31)-1 = 30 → 2026-07-31
        $data = $this->service->proxDataConsolidacao('2026-05-31', makeProgramaV1('BIMESTRAL', 31));
        expect($data)->toBe('2026-07-31');
    });

    test('TRIMESTRAL avança 2 meses (era correto e continua)', function () {
        // dia 10 < 20 → incMonth = 2 (sem ++) → 2026-04-01 + 2 meses = 2026-06-01; min(30,20)-1 = 19 dias → 2026-06-20
        $data = $this->service->proxDataConsolidacao('2026-04-10', makeProgramaV1('TRIMESTRAL', 20));
        expect($data)->toBe('2026-06-20');
    });

    test('SEMESTRAL avança 5 meses — BUG CORRIGIDO: o default antigo sobrescrevia com 0', function () {
        // Antes: fall-through chegava ao default e incMonth virava 0 (comportamento de MENSAL)
        // Agora: incMonth = 5; dia 10 < 20 → sem ++ → 2026-04-01 + 5 meses = 2026-09-01 + min(30,20)-1 = 19 dias → 2026-09-20
        $data = $this->service->proxDataConsolidacao('2026-04-10', makeProgramaV1('SEMESTRAL', 20));
        expect($data)->toBe('2026-09-20');
    });

    test('SEMESTRAL com dia >= valor avança 6 meses', function () {
        // 31 >= 31 → incMonth = 5+1 = 6 → 2026-11-01 + min(30,31)-1 = 29 dias → 2026-11-30
        $data = $this->service->proxDataConsolidacao('2026-05-31', makeProgramaV1('SEMESTRAL', 31));
        expect($data)->toBe('2026-11-30');
    });

    test('DIAS soma diretamente os dias', function () {
        $data = $this->service->proxDataConsolidacao('2026-05-10', makeProgramaV1('DIAS', 15));
        expect($data)->toBe('2026-05-25');
    });

    test('periodicidade desconhecida usa o caminho mensal (default 0) — mesma semântica do V2', function () {
        $data = $this->service->proxDataConsolidacao('2026-04-10', makeProgramaV1('ANUAL', 20));
        expect($data)->toBe('2026-04-20');
    });
});
