<?php

namespace Tests\IntegrationTenant\Migrations;

use App\Models\PlanoEntrega;
use Illuminate\Support\Facades\Schema;

uses()->group('integration-tenant');

test('coluna versao_tela existe com default 1 e novo registro sem o campo fica com 1', function () {
    expect(Schema::hasColumn('planos_entregas', 'versao_tela'))->toBeTrue();

    $plano = PlanoEntrega::factory()->create([
        'criacao_usuario_id' => \App\Models\Usuario::factory()->create()->id,
    ]);

    expect((int) $plano->fresh()->versao_tela)->toBe(1);
});
