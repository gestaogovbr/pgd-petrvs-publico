<?php

use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
 * Regressão de segurança dos endpoints genéricos (defaultRoutes):
 * APPSEC-001 (upload/delete-file) e APPSEC-002 (SQL injection no query).
 */

beforeEach(function (): void {
    Sanctum::actingAs(Usuario::factory()->create());
    $this->withHeader('X-ENTIDADE', $this->tenantId);
});

function appsecQueryPayload(array $where = [], array $orderBy = []): array
{
    return [
        'page' => 1,
        'limit' => 5,
        'where' => $where,
        'orderBy' => $orderBy,
        'with' => [],
    ];
}

test('APPSEC-002 - query aceita campos legítimos', function (): void {
    $response = $this->postJson('/api/Cidade/query', appsecQueryPayload(
        [['nome', 'like', '%a%']],
        [['nome', 'asc']]
    ));

    $response->assertOk()->assertJsonPath('success', true);
});

test('APPSEC-002 - query rejeita SQL injection no nome do campo do where', function (string $campo): void {
    $response = $this->postJson('/api/Cidade/query', appsecQueryPayload([[$campo, '==', 1]]));

    $response->assertStatus(400)->assertJsonPath('error', 'Campo de consulta inválido.');
    expect($response->json('rows'))->toBeNull();
})->with([
    'tautologia' => 'id) OR 1=1 OR (1',
    'subquery' => 'id = (SELECT 1) OR (1',
    'comentario' => 'id -- ',
    'join path' => 'uf.sigla) OR (1',
]);

test('APPSEC-002 - query rejeita SQL injection no orderBy', function (): void {
    $response = $this->postJson('/api/Cidade/query', appsecQueryPayload([], [['nome, (SELECT SLEEP(1))', 'asc']]));

    $response->assertStatus(400)->assertJsonPath('error', 'Campo de consulta inválido.');
});

test('APPSEC-002 - search-text rejeita SQL injection em fields', function (): void {
    $response = $this->postJson('/api/Cidade/search-text', [
        'query' => 'a',
        'fields' => ['nome) OR (1=1'],
        'where' => [],
        'orderBy' => [],
    ]);

    expect($response->json('error'))->toBe('Campo de consulta inválido.');
    expect($response->json('success'))->not->toBeTrue();
});

test('APPSEC-001 - upload recusa arquivo executável no disco público', function (string $path, string $name): void {
    Storage::fake('local');

    $response = $this->post('/api/Cidade/upload', [
        'path' => $path,
        'name' => $name,
        'file' => UploadedFile::fake()->createWithContent('x', '<?php echo 1;'),
    ]);

    $response->assertStatus(400);
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'php no public' => ['public', 'shell.php'],
    'html no public' => ['public', 'xss.html'],
    'php em pasta privada' => ['documentos', 'shell.php'],
    'extensao dupla' => ['documentos', 'shell.php.jpg'],
    'travessia' => ['documentos/../../public', 'a.pdf'],
]);

test('APPSEC-001 - upload legítimo continua funcionando', function (): void {
    Storage::fake('local');

    $response = $this->post('/api/Cidade/upload', [
        'path' => 'documentos',
        'name' => 'relatorio.pdf',
        'file' => UploadedFile::fake()->create('relatorio.pdf', 10, 'application/pdf'),
    ]);

    $response->assertOk()->assertJsonPath('success', true);
    Storage::disk('local')->assertExists('documentos/relatorio.pdf');
});

test('APPSEC-001 - delete-file recusa travessia de diretório', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('documentos/manter.pdf', 'x');

    $response = $this->post('/api/Cidade/delete-file', ['file' => 'documentos/../../.env']);

    $response->assertStatus(400);
    Storage::disk('local')->assertExists('documentos/manter.pdf');
});
