<?php

use App\Http\Controllers\SeederController;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

uses(TestCase::class);

function seederExecuteRequest(array $data): \Illuminate\Http\Request
{
    return \Illuminate\Http\Request::create('/api/Seeder/execute', 'POST', $data);
}

function bindTenantRepositoryMock(array $existentes): void
{
    $read = \Mockery::mock(\App\Repository\Tenant\Contracts\TenantReadRepositoryContract::class);
    $write = \Mockery::mock(\App\Repository\Tenant\Contracts\TenantWriteRepositoryContract::class);
    $read->shouldReceive('findById')->andReturnUsing(
        fn (string|int $id) => in_array((string) $id, $existentes, true)
            ? new \App\Models\Tenant(['id' => $id])
            : null
    );

    app()->instance(\App\Repository\TenantRepository::class, new \App\Repository\TenantRepository($read, $write));
}

afterEach(function () {
    Mockery::close();
});

describe('SeederController::execute — BE-003 (command injection via id)', function () {

    test('id inválido (shell metachar) é rejeitado com 400 e NUNCA chama artisan', function () {
        Artisan::shouldReceive('call')->never();

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => 'uuid-valido; rm -rf /',
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_BAD_REQUEST)
            ->and($payload['error'] ?? '')->toContain('inválido');
    });

    test('id com backtick/injeção é rejeitado', function () {
        Artisan::shouldReceive('call')->never();

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => '`whoami`',
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_BAD_REQUEST)
            ->and($payload['error'] ?? '')->toContain('inválido');
    });

    test('id nulo/vazio executa para todos os tenants (sem --tenants), sem shell', function () {
        Artisan::shouldReceive('call')
            ->once()
            ->with('tenants:run', \Mockery::on(function ($params) {
                return $params['commandname'] === 'db:seed'
                    && $params['--option'] === ['class=Database\\Seeders\\DatabaseSeeder', 'force=1']
                    && !array_key_exists('--tenants', $params);
            }))
            ->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('seeded');

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => null,
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_OK)
            ->and($payload['message'] ?? '')->toContain('sucesso');
    });

    test('id UUID válido (e lista) chega ao artisan como array de tenants', function () {
        $uuid1 = '123e4567-e89b-12d3-a456-426614174000';
        $uuid2 = '123e4567-e89b-12d3-a456-426614174001';
        bindTenantRepositoryMock([$uuid1, $uuid2]);
        Artisan::shouldReceive('call')
            ->once()
            ->with('tenants:run', \Mockery::on(function ($params) use ($uuid1, $uuid2) {
                return $params['--tenants'] === [$uuid1, $uuid2]
                    && in_array('force=1', $params['--option'], true);
            }))
            ->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('seeded');

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => "$uuid1, $uuid2",
        ]));

        expect($response->getStatusCode())->toBe(Response::HTTP_OK);
    });

    test('ids reais do painel (mgi, mgiip, tmgi) são aceitos e chegam como array', function () {
        bindTenantRepositoryMock(['mgi', 'mgiip', 'tmgi']);
        Artisan::shouldReceive('call')
            ->once()
            ->with('tenants:run', \Mockery::on(function ($params) {
                return $params['--tenants'] === ['mgi', 'mgiip', 'tmgi']
                    && in_array('force=1', $params['--option'], true);
            }))
            ->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('seeded');

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => 'mgi, mgiip, tmgi',
        ]));

        expect($response->getStatusCode())->toBe(Response::HTTP_OK);
    });

    test('id com ponto (path traversal) é rejeitado', function () {
        Artisan::shouldReceive('call')->never();

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => '../../etc',
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_BAD_REQUEST)
            ->and($payload['error'] ?? '')->toContain('inválido');
    });

    test('id acima de 64 caracteres é rejeitado', function () {
        Artisan::shouldReceive('call')->never();

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => str_repeat('a', 65),
        ]));

        expect($response->getStatusCode())->toBe(Response::HTTP_BAD_REQUEST);
    });

    test('tenant inexistente (formato ok) responde 400 sem chamar artisan', function () {
        Artisan::shouldReceive('call')->never();
        bindTenantRepositoryMock([]);

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'CidadeSeeder',
            'id' => 'naoexiste99',
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_BAD_REQUEST)
            ->and($payload['error'] ?? '')->toContain('não encontrado');
    });

    test('seeder inexistente continua 400 sem chamar artisan', function () {
        Artisan::shouldReceive('call')->never();

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'NaoExiste',
            'id' => '123e4567-e89b-12d3-a456-426614174000',
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_BAD_REQUEST)
            ->and($payload['error'] ?? '')->toContain('não existe');
    });

    test('exit code != 0 retorna 500 com output', function () {
        bindTenantRepositoryMock(['123e4567-e89b-12d3-a456-426614174000']);
        Artisan::shouldReceive('call')->once()->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn('erro simulado');

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => '123e4567-e89b-12d3-a456-426614174000',
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_INTERNAL_SERVER_ERROR)
            ->and($payload['output'] ?? '')->toBe('erro simulado');
    });

    test('estrutural: o controller não contém mais exec/shell exec', function () {
        $source = file_get_contents(app_path('Http/Controllers/SeederController.php'));

        expect($source)->not->toContain('exec(', 'command injection: exec() removido')
            ->and($source)->not->toContain('shell_exec')
            ->and($source)->not->toContain('proc_open')
            ->and($source)->toContain('Artisan::call');
    });

    test('seederName malformado (do PR 2851) é rejeitado antes do class_exists', function () {
        Artisan::shouldReceive('call')->never();

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder\\Foo;evil',
            'id' => null,
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($response->getStatusCode())->toBe(Response::HTTP_BAD_REQUEST)
            ->and($payload['error'] ?? '')->toContain('Nome de seeder inválido');
    });

    test('id numérico (int) é convertido para string e aceito (do PR 2851)', function () {
        bindTenantRepositoryMock(['123']);
        Artisan::shouldReceive('call')
            ->once()
            ->with('tenants:run', \Mockery::on(function ($params) {
                return $params['--tenants'] === ['123'];
            }))
            ->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('seeded');

        $controller = new SeederController();
        $request = \Illuminate\Http\Request::create('/api/Seeder/execute', 'POST', [
            'seeder' => 'DatabaseSeeder',
            'id' => 123,
        ]);
        $response = $controller->execute($request);

        expect($response->getStatusCode())->toBe(Response::HTTP_OK);
    });

    test('mensagens de erro não refletem o valor enviado (sem echo do input)', function () {
        Artisan::shouldReceive('call')->never();

        $controller = new SeederController();
        $response = $controller->execute(seederExecuteRequest([
            'seeder' => 'DatabaseSeeder',
            'id' => 'x; cat /etc/passwd',
        ]));

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($payload['error'] ?? '')->not->toContain('passwd')
            ->and($payload['error'] ?? '')->not->toContain('/etc');
    });
});
