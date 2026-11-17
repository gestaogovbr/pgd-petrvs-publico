<?php

use App\Enums\RepeticaoUnidade;
use App\V2\PlanoEntrega\Entrega\Support\ProximaRepeticaoCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class);

describe('ProximaRepeticaoCalculator::calcular', function () {

    test('hoje antes do início da entrega retorna o próprio início (1º ciclo)', function () {
        $proxima = ProximaRepeticaoCalculator::calcular(
            '2026-12-01',
            '2026-12-31',
            5,
            RepeticaoUnidade::DIA,
            Carbon::parse('2026-11-16'),
        );

        expect($proxima)->not->toBeNull()
            ->and($proxima->toDateString())->toBe('2026-12-01');
    });

    test('entrega já iniciada retorna o início do próximo ciclo (meio do ciclo 1)', function () {
        // 10 dias (02/11 a 11/11), ciclos de 5 dias: 02-06 e 07-11.
        $proxima = ProximaRepeticaoCalculator::calcular(
            '2026-11-02',
            '2026-11-11',
            5,
            RepeticaoUnidade::DIA,
            Carbon::parse('2026-11-05'),
        );

        expect($proxima)->not->toBeNull()
            ->and($proxima->toDateString())->toBe('2026-11-07');
    });

    test('hoje no último ciclo retorna null (última repetição, sem data)', function () {
        // 07/11 é o início do último ciclo (2 de 2); 08/11 também pertence a ele.
        $noInicioDoUltimoCiclo = ProximaRepeticaoCalculator::calcular(
            '2026-11-02',
            '2026-11-11',
            5,
            RepeticaoUnidade::DIA,
            Carbon::parse('2026-11-07'),
        );
        $dentroDoUltimoCiclo = ProximaRepeticaoCalculator::calcular(
            '2026-11-02',
            '2026-11-11',
            5,
            RepeticaoUnidade::DIA,
            Carbon::parse('2026-11-08'),
        );

        expect($noInicioDoUltimoCiclo)->toBeNull()
            ->and($dentroDoUltimoCiclo)->toBeNull();
    });

    test('hoje após o fim da entrega retorna null', function () {
        $proxima = ProximaRepeticaoCalculator::calcular(
            '2026-11-02',
            '2026-11-11',
            5,
            RepeticaoUnidade::DIA,
            Carbon::parse('2026-11-20'),
        );

        expect($proxima)->toBeNull();
    });

    test('hoje no próprio dia de início retorna o início do ciclo 2', function () {
        $proxima = ProximaRepeticaoCalculator::calcular(
            '2026-11-02',
            '2026-11-11',
            5,
            RepeticaoUnidade::DIA,
            Carbon::parse('2026-11-02'),
        );

        expect($proxima)->not->toBeNull()
            ->and($proxima->toDateString())->toBe('2026-11-07');
    });

    test('unidade SEMANA usa 7 dias por ciclo', function () {
        // 42 dias (02/11 a 13/12), ciclos de 1 semana: 6 ciclos.
        $proxima = ProximaRepeticaoCalculator::calcular(
            '2026-11-02',
            '2026-12-13',
            1,
            RepeticaoUnidade::SEMANA,
            Carbon::parse('2026-11-10'),
        );

        expect($proxima)->not->toBeNull()
            ->and($proxima->toDateString())->toBe('2026-11-16');
    });

    test('unidade MES usa 30 dias por ciclo', function () {
        // 61 dias (01/01 a 02/03), ciclos de 30 dias: 2 ciclos (01-30/01 e 31/01-01/03).
        $noPrimeiroCiclo = ProximaRepeticaoCalculator::calcular(
            '2026-01-01',
            '2026-03-02',
            1,
            RepeticaoUnidade::MES,
            Carbon::parse('2026-01-20'),
        );
        $noUltimoCiclo = ProximaRepeticaoCalculator::calcular(
            '2026-01-01',
            '2026-03-02',
            1,
            RepeticaoUnidade::MES,
            Carbon::parse('2026-02-01'),
        );

        expect($noPrimeiroCiclo)->not->toBeNull()
            ->and($noPrimeiroCiclo->toDateString())->toBe('2026-01-31')
            ->and($noUltimoCiclo)->toBeNull();
    });

    test('dados incompletos retornam null', function () {
        expect(ProximaRepeticaoCalculator::calcular(null, '2026-11-11', 5, RepeticaoUnidade::DIA, Carbon::parse('2026-11-05')))->toBeNull()
            ->and(ProximaRepeticaoCalculator::calcular('2026-11-02', null, 5, RepeticaoUnidade::DIA, Carbon::parse('2026-11-05')))->toBeNull()
            ->and(ProximaRepeticaoCalculator::calcular('2026-11-02', '2026-11-11', null, RepeticaoUnidade::DIA, Carbon::parse('2026-11-05')))->toBeNull()
            ->and(ProximaRepeticaoCalculator::calcular('2026-11-02', '2026-11-11', 5, null, Carbon::parse('2026-11-05')))->toBeNull();
    });

    test('valor inválido (zero/negativo) ou período vencido sem ciclos completos retornam null', function () {
        expect(ProximaRepeticaoCalculator::calcular('2026-11-02', '2026-11-11', 0, RepeticaoUnidade::DIA, Carbon::parse('2026-11-05')))->toBeNull()
            ->and(ProximaRepeticaoCalculator::calcular('2026-11-02', '2026-11-11', -5, RepeticaoUnidade::DIA, Carbon::parse('2026-11-05')))->toBeNull()
            // Período de 10 dias com ciclo de 30 dias: nenhum ciclo completo.
            ->and(ProximaRepeticaoCalculator::calcular('2026-11-02', '2026-11-11', 30, RepeticaoUnidade::DIA, Carbon::parse('2026-11-05')))->toBeNull()
            // data_fim antes de data_inicio.
            ->and(ProximaRepeticaoCalculator::calcular('2026-11-11', '2026-11-02', 5, RepeticaoUnidade::DIA, Carbon::parse('2026-11-05')))->toBeNull();
    });

    test('retorna CarbonImmutable', function () {
        $proxima = ProximaRepeticaoCalculator::calcular(
            '2026-11-02',
            '2026-11-11',
            5,
            RepeticaoUnidade::DIA,
            Carbon::parse('2026-11-05'),
        );

        expect($proxima)->toBeInstanceOf(CarbonImmutable::class);
    });
});
