<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\V2\PlanoEntrega\Entrega\DTOs\HistoricoEntregaLinhaDTO;
use Tests\TestCase;

uses(TestCase::class);

describe('HistoricoEntregaLinhaDTO (#2431 RN90-95)', function () {

    test('mapeia codigo para acao', function () {
        $iniciar = HistoricoEntregaLinhaDTO::fromStatus(['codigo' => 'EM_ANDAMENTO', 'justificativa' => 'Entrega iniciada.', 'data_hora' => null, 'responsavel' => null]);
        $continuar = HistoricoEntregaLinhaDTO::fromStatus(['codigo' => 'EM_ANDAMENTO', 'justificativa' => 'Entrega retomada.', 'data_hora' => null, 'responsavel' => null]);
        $pausar = HistoricoEntregaLinhaDTO::fromStatus(['codigo' => 'PAUSADA', 'justificativa' => 'x', 'data_hora' => null, 'responsavel' => null]);
        $finalizar = HistoricoEntregaLinhaDTO::fromStatus(['codigo' => 'FINALIZADA', 'justificativa' => 'Entrega finalizada.', 'data_hora' => null, 'responsavel' => null]);

        expect($iniciar->acao)->toBe('Iniciar')
            ->and($continuar->acao)->toBe('Continuar')
            ->and($pausar->acao)->toBe('Pausar')
            ->and($finalizar->acao)->toBe('Finalizar');
    });

    test('RN91 - justificativa vazia vira "Não se aplica"', function () {
        $semJust = HistoricoEntregaLinhaDTO::fromStatus(['codigo' => 'FINALIZADA', 'justificativa' => null, 'data_hora' => null, 'responsavel' => null]);

        expect($semJust->justificativa)->toBe('Não se aplica');
    });

    test('preserva justificativa e responsável no toArray', function () {
        $linha = HistoricoEntregaLinhaDTO::fromStatus(['codigo' => 'PAUSADA', 'justificativa' => 'Aguardando insumo', 'data_hora' => '2026-09-03 09:00:00', 'responsavel' => 'Ana']);
        $arr = $linha->toArray();

        expect($arr['acao'])->toBe('Pausar')
            ->and($arr['justificativa'])->toBe('Aguardando insumo')
            ->and($arr['responsavel'])->toBe('Ana')
            ->and($arr['data_hora'])->toBe('2026-09-03 09:00:00');
    });
});
