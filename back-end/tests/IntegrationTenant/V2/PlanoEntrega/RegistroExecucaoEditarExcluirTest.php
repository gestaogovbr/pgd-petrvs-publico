<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Enums\EntregaSituacao;
use App\Enums\PlanoEntregaStatus;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\Repository\PlanoEntregaEntregaRegistroExecucaoRepository;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\PlanoEntregaEntregaRegistroExecucaoService;
use App\Exceptions\ValidateException;
use Illuminate\Support\Facades\Bus;
use Tests\DatabaseTenantTestCase;

/** Edição e exclusão de Registros de Execução com recálculo em cadeia. */
function registroDominioUpdate(string $planoEntregaId, string $entregaId, string $registroId, string $periodoInicio, string $periodoFim, ?float $realizado, ?float $acumulado, ?string $detalhamento = 'Detalhamento'): RegistroExecucaoUpdateDTO
{
    return new RegistroExecucaoUpdateDTO(
        planoEntregaId: $planoEntregaId,
        entregaId: $entregaId,
        registroId: $registroId,
        periodoInicio: $periodoInicio,
        periodoFim: $periodoFim,
        realizadoPeriodo: $realizado,
        acumulado: $acumulado,
        detalhamento: $detalhamento,
    );
}

describe('RegistroExecucaoService editar/excluir (v2 E2E)', function () {

    beforeEach(function () {
        Bus::fake();
        $this->service = app(PlanoEntregaEntregaRegistroExecucaoService::class);
        $this->repository = app(PlanoEntregaEntregaRegistroExecucaoRepository::class);
    });

    function criarContextoAutenticado(): array
    {
        $usuario = Usuario::factory()->create();
        $plano = PlanoEntrega::factory()->create(['status' => PlanoEntregaStatus::ATIVO->value]);
        $unidadeId = $plano->unidade_id;
        UnidadeIntegranteAtribuicao::factory()->gestor()
            ->paraUsuarioUnidade($usuario->id, $unidadeId)->create();
        auth()->login($usuario);

        return [$usuario, $plano];
    }

    function criarEntregaAtiva(PlanoEntrega $plano): PlanoEntregaEntrega
    {
        return PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'data_inicio' => '2026-11-01',
            'data_fim' => '2026-12-31',
            'situacao' => EntregaSituacao::EM_ANDAMENTO->value,
            'meta' => ['quantitativo' => 100],
            'realizado' => ['quantitativo' => 0],
        ]);
    }

    function criarRegistroNaEntrega(PlanoEntregaEntrega $entrega, string $usuarioId, string $periodoInicio, string $periodoFim, float $realizado, float $acumulado): PlanoEntregaEntregaRegistroExecucao
    {
        return app(PlanoEntregaEntregaRegistroExecucaoRepository::class)->create([
            'plano_entrega_entrega_id' => $entrega->id,
            'usuario_id' => $usuarioId,
            'periodo_inicio' => $periodoInicio,
            'periodo_fim' => $periodoFim,
            'realizado_periodo' => $realizado,
            'acumulado' => $acumulado,
            'detalhamento' => 'Detalhamento do período',
        ]);
    }

    test('edita um registro do MEIO da cadeia (por realizado) e recalcula os posteriores', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        $r2 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', 20, 30);
        $r3 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-21', '2026-11-30', 40, 70);

        $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $r2->id, '2026-11-11', '2026-11-20', 25.0, null));

        $this->assertSame('25.00', (string) $r2->refresh()->realizado_periodo);
        $this->assertSame('35.00', (string) $r2->refresh()->acumulado);
        $this->assertSame('75.00', (string) $r3->refresh()->acumulado);
        $this->assertSame('10.00', (string) $r1->refresh()->acumulado);
        $this->assertSame(75.0, (float) $entrega->refresh()->realizado->quantitativo);
    });

    test('edita um registro do MEIO da cadeia (por acumulado) recalculando o realizado do período', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        $r2 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', 20, 30);
        $r3 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-21', '2026-11-30', 40, 70);

        $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $r2->id, '2026-11-11', '2026-11-20', null, 50.0));

        $this->assertSame('50.00', (string) $r2->refresh()->acumulado);
        $this->assertSame('40.00', (string) $r2->refresh()->realizado_periodo);
        $this->assertSame('90.00', (string) $r3->refresh()->acumulado);
    });

    test('edita por acumulado REDUZINDO o próprio acumulado: o anterior ignora a versão antiga do registro', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        $r2 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', 20, 30);
        $r3 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-21', '2026-11-30', 40, 70);

        $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $r2->id, '2026-11-11', '2026-11-20', null, 25.0));

        $this->assertSame('25.00', (string) $r2->refresh()->acumulado);
        $this->assertSame('15.00', (string) $r2->refresh()->realizado_periodo);
        $this->assertSame('65.00', (string) $r3->refresh()->acumulado);
    });

    test('edita o PRIMEIRO registro por acumulado: sem anterior, o realizado é o próprio acumulado', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        $r2 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', 20, 30);

        $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $r1->id, '2026-11-01', '2026-11-10', null, 5.0));

        $this->assertSame('5.00', (string) $r1->refresh()->realizado_periodo);
        $this->assertSame('25.00', (string) $r2->refresh()->acumulado);
    });

    test('exclui um registro do MEIO e recalcula os acumulados dos posteriores', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        $r2 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', 20, 30);
        $r3 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-21', '2026-11-30', 40, 70);

        $this->service->delete($plano->id, $entrega->id, $r2->id);

        $this->assertSoftDeleted('planos_entregas_entregas_registros_execucao', ['id' => $r2->id]);
        $this->assertSame('10.00', (string) $r1->refresh()->acumulado);
        $this->assertSame('50.00', (string) $r3->refresh()->acumulado);
        $this->assertSame(50.0, (float) $entrega->refresh()->realizado->quantitativo);
    });

    test('exclui o ÚLTIMO registro: realizado da entrega volta ao acumulado do novo último', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        $r2 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', 20, 30);
        $r3 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-21', '2026-11-30', 40, 70);

        $this->service->delete($plano->id, $entrega->id, $r3->id);

        $this->assertSoftDeleted('planos_entregas_entregas_registros_execucao', ['id' => $r3->id]);
        $this->assertSame('30.00', (string) $r2->refresh()->acumulado);
        $this->assertSame(30.0, (float) $entrega->refresh()->realizado->quantitativo);
    });

    test('bloqueia edição quando o Plano não está Em Execução', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $plano->forceFill(['status' => PlanoEntregaStatus::CONCLUIDO->value])->save();
        $plano->refresh();
        $entrega = criarEntregaAtiva($plano);
        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);

        $this->expectException(ValidateException::class);
        $this->expectExceptionMessage('Em Execução');

        $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $r1->id, '2026-11-02', '2026-11-10', 15.0, null));
    });

    test('bloqueia exclusão quando o Plano não está Em Execução', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $plano->forceFill(['status' => PlanoEntregaStatus::CONCLUIDO->value])->save();
        $plano->refresh();
        $entrega = criarEntregaAtiva($plano);
        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);

        $this->expectException(ValidateException::class);
        $this->expectExceptionMessage('Em Execução');

        $this->service->delete($plano->id, $entrega->id, $r1->id);
    });

    test('bloqueia edição e exclusão quando a Entrega está FINALIZADA', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);
        $entrega->update(['situacao' => EntregaSituacao::FINALIZADA->value]);
        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);

        try {
            $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $r1->id, '2026-11-02', '2026-11-10', 15.0, null));
            $this->fail('A edição deveria ser bloqueada.');
        } catch (ValidateException $e) {
            $this->assertStringContainsString('Finalizada', $e->getMessage());
        }

        $this->expectException(ValidateException::class);
        $this->expectExceptionMessage('Finalizada');
        $this->service->delete($plano->id, $entrega->id, $r1->id);
    });

    test('edição de registro legado (realizado negativo) viola as regras e retorna erro', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        // Registro legado migrado da v1 com realizado negativo.
        $legado = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', -5, 5);

        $this->expectException(ValidateException::class);
        $this->expectExceptionMessage('negativo');

        $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $legado->id, '2026-11-11', '2026-11-20', -8.0, null));
    });

    test('edição que sobrepõe período de outro registro retorna erro', function () {
        [$usuario, $plano] = criarContextoAutenticado();
        $entrega = criarEntregaAtiva($plano);

        $r1 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-01', '2026-11-10', 10, 10);
        $r2 = criarRegistroNaEntrega($entrega, $usuario->id, '2026-11-11', '2026-11-20', 20, 30);

        $this->expectException(ValidateException::class);
        $this->expectExceptionMessage('período');

        $this->service->update(registroDominioUpdate($plano->id, $entrega->id, $r2->id, '2026-11-01', '2026-11-10', 20.0, null));
    });
});
