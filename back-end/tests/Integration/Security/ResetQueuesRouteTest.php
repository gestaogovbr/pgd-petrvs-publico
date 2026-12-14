<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;

/*
 * APPSEC-003: /config/resetqueues não pode ser acionado sem sessão do painel.
 * Redis e Artisan são mockados para que, mesmo em caso de regressão, o teste
 * nunca limpe o Redis/filas reais do ambiente de desenvolvimento.
 */
test('APPSEC-003 - resetqueues exige sessão do painel', function (): void {
    Redis::shouldReceive('connection')->never();
    Artisan::shouldReceive('call')->never();

    $response = $this->getJson('/config/resetqueues');

    $response->assertStatus(401)->assertJsonPath('error', 'Não autorizado');
});
