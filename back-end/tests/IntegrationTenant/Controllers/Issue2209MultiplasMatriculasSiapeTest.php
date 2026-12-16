<?php

use App\Models\Capacidade;
use App\Models\Documento;
use App\Models\DocumentoAssinatura;
use App\Models\PlanoTrabalho;
use App\Models\Perfil;
use App\Models\SiapeListaUORGS;
use App\Models\TipoCapacidade;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\Services\Siape\BuscarDados\BuscarDadosSiapeServidor;
use App\Services\Siape\BuscarDados\BuscarDadosSiapeUnidade;
use App\Services\Siape\BuscarDados\BuscarDadosSiapeUnidades;
use App\Services\Siape\ProcessaDadosSiapeBD;
use App\Services\SiapeIndividualService;
use App\Services\DocumentoService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Bus::fake();

    if (!Schema::connection('tenant')->hasTable('cargas_individuais_siape_relatorios')) {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/tenant/2026_04_22_000000_create_cargas_individuais_siape_relatorios_table.php',
            '--database' => 'tenant',
            '--force' => true,
        ]);
    }
});

afterEach(function () {
    Mockery::close();
});

function issue2209UsuarioAutorizado(): Usuario
{
    $perfil = Perfil::factory()->create();
    $tipoCapacidade = TipoCapacidade::create([
        'id' => (string) Str::uuid(),
        'codigo' => 'MOD_SIAPE_RELATORIO_CARGA',
        'descricao' => 'Relatorio de carga individual SIAPE',
    ]);
    Capacidade::create([
        'id' => (string) Str::uuid(),
        'perfil_id' => $perfil->id,
        'tipo_capacidade_id' => $tipoCapacidade->id,
    ]);

    return Usuario::factory()->create(['perfil_id' => $perfil->id]);
}

/**
 * @param array<int, array{matricula: string, unidade: string, email: string}> $vinculos
 */
function issue2209XmlFuncionais(array $vinculos): string
{
    $dados = collect($vinculos)->map(fn(array $vinculo) => <<<XML
        <tipo:DadosFuncionais>
            <matriculaSiape>{$vinculo['matricula']}</matriculaSiape>
            <codUorgExercicio>{$vinculo['unidade']}</codUorgExercicio>
            <codUorgLotacao>{$vinculo['unidade']}</codUorgLotacao>
            <codSitFuncional>1</codSitFuncional>
            <nomeSitFuncional>ATIVO PERMANENTE</nomeSitFuncional>
            <emailInstitucional>{$vinculo['email']}</emailInstitucional>
            <dataOcorrIngressoOrgao>01012024</dataOcorrIngressoOrgao>
            <nomeJornada>40 horas semanais</nomeJornada>
            <codJornada>40</codJornada>
            <participaPGD>sim</participaPGD>
            <modalidadePGD>presencial</modalidadePGD>
        </tipo:DadosFuncionais>
    XML)->implode("\n");

    return <<<XML
    <soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
        <soap:Body>
            <ns1:consultaDadosFuncionaisResponse xmlns:ns1="http://servico.wssiapenet" xmlns:tipo="http://tipo.servico.wssiapenet">
                <out>{$dados}</out>
            </ns1:consultaDadosFuncionaisResponse>
        </soap:Body>
    </soap:Envelope>
    XML;
}

function issue2209XmlPessoais(): string
{
    return <<<'XML'
    <soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
        <soap:Body>
            <ns1:consultaDadosPessoaisResponse xmlns:ns1="http://servico.wssiapenet">
                <out>
                    <nome>Servidor Multiplos Vinculos</nome>
                    <nomeSexo>MASCULINO</nomeSexo>
                    <nomeMunicipNasc>Brasilia</nomeMunicipNasc>
                    <ufNascimento>DF</ufNascimento>
                    <dataNascimento>01011990</dataNascimento>
                </out>
            </ns1:consultaDadosPessoaisResponse>
        </soap:Body>
    </soap:Envelope>
    XML;
}

function issue2209XmlUnidade(string $codigo): string
{
    return <<<XML
    <soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
        <soap:Body>
            <ns1:dadosUorgResponse xmlns:ns1="http://servico.wssiapenet">
                <out>
                    <codUorg>{$codigo}</codUorg>
                    <codUorgPai></codUorgPai>
                    <codUorgPagadora>{$codigo}</codUorgPagadora>
                    <nomeExtendido>Unidade {$codigo}</nomeExtendido>
                    <siglaUorg>U{$codigo}</siglaUorg>
                    <dataUltimaTransacao>01012024</dataUltimaTransacao>
                </out>
            </ns1:dadosUorgResponse>
        </soap:Body>
    </soap:Envelope>
    XML;
}

/**
 * @param array<int, array{matricula: string, unidade: string, email: string}> $vinculos
 */
function issue2209ConfigurarSiape(array $vinculos): void
{
    SiapeListaUORGS::create([
        'id' => (string) Str::uuid(),
        'response' => '<uorgs />',
        'processado' => 0,
    ]);

    $buscarDadosServidor = Mockery::mock(BuscarDadosSiapeServidor::class);
    $buscarDadosServidor->shouldReceive('consultaDadosFuncionais')->andReturn('issue-2209-funcionais');
    $buscarDadosServidor->shouldReceive('consultaDadosPessoais')->andReturn('issue-2209-pessoais');
    $buscarDadosServidor->shouldReceive('executaRequisicao')
        ->with('issue-2209-funcionais')
        ->andReturn(issue2209XmlFuncionais($vinculos));
    $buscarDadosServidor->shouldReceive('executaRequisicao')
        ->with('issue-2209-pessoais')
        ->andReturn(issue2209XmlPessoais());

    $buscarDadosUnidade = Mockery::mock(BuscarDadosSiapeUnidade::class);
    $buscarDadosUnidade->shouldReceive('getCpf')->andReturn('00000000000');
    $buscarDadosUnidade->shouldReceive('getUorgAsXml')
        ->andReturnUsing(fn(...$argumentos) => 'issue-2209-unidade-' . end($argumentos));
    $buscarDadosUnidade->shouldReceive('executaRequisicao')
        ->andReturnUsing(function (string $request): string {
            $codigo = Str::afterLast($request, '-');

            return issue2209XmlUnidade($codigo);
        });
    $buscarDadosUnidade->shouldReceive('getUnidades')->andReturn(
        collect($vinculos)->map(fn(array $vinculo) => [
            'codigo' => $vinculo['unidade'],
            'dataUltimaTransacao' => '01012024',
        ])->all()
    );

    $buscarDadosUnidades = Mockery::mock(BuscarDadosSiapeUnidades::class);
    $buscarDadosUnidades->shouldReceive('listaUorgs')->andReturnNull();

    $siapeService = app(SiapeIndividualService::class);
    $reflection = new ReflectionClass(SiapeIndividualService::class);

    foreach ([
        'buscarDadosSiapeServidor' => $buscarDadosServidor,
        'buscarDadosSiapeUnidade' => $buscarDadosUnidade,
        'buscarDadosSiapeUnidades' => $buscarDadosUnidades,
        'processaDadosSiape' => new ProcessaDadosSiapeBD(),
    ] as $property => $value) {
        $reflectionProperty = $reflection->getProperty($property);
        $reflectionProperty->setAccessible(true);
        $reflectionProperty->setValue($siapeService, $value);
    }

    app()->instance(SiapeIndividualService::class, $siapeService);
}

function issue2209AssertLotacao(string $cpf, string $matricula, string $codigoUnidade): void
{
    $usuario = Usuario::where('cpf', $cpf)->where('matricula', $matricula)->first();
    $unidade = Unidade::where('codigo', $codigoUnidade)->first();

    expect($usuario)->not->toBeNull()
        ->and($unidade)->not->toBeNull();

    $integrante = UnidadeIntegrante::where('usuario_id', $usuario->id)
        ->where('unidade_id', $unidade->id)
        ->first();

    expect($integrante)->not->toBeNull();

    test()->assertDatabaseHas('unidades_integrantes_atribuicoes', [
        'unidade_integrante_id' => $integrante->id,
        'atribuicao' => 'LOTADO',
        'deleted_at' => null,
    ], 'tenant');
}

test('issue 2209 - processamento e relatorio preservam tres matriculas em lotacoes distintas', function () {
    $cpf = '52998224725';
    Perfil::firstOrCreate(
        ['nivel' => 5],
        ['nome' => 'Participante', 'descricao' => 'Participante']
    );
    $vinculos = [
        ['matricula' => '1002209', 'unidade' => '22091', 'email' => 'vinculo1@teste.gov.br'],
        ['matricula' => '2002209', 'unidade' => '22092', 'email' => 'vinculo2@teste.gov.br'],
        ['matricula' => '4002209', 'unidade' => '22093', 'email' => 'vinculo4@teste.gov.br'],
    ];

    foreach ($vinculos as $vinculo) {
        Unidade::factory()->create([
            'codigo' => $vinculo['unidade'],
            'sigla' => 'U' . $vinculo['unidade'],
            'nome' => 'Unidade ' . $vinculo['unidade'],
        ]);
    }

    issue2209ConfigurarSiape($vinculos);

    $usuarioAutorizado = issue2209UsuarioAutorizado();
    Sanctum::actingAs($usuarioAutorizado);

    $processamento = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/usuario/processar-siape', ['cpf' => $cpf]);

    $processamento->assertOk();
    $processamento->assertJsonPath('success', true);
    $processamento->assertJsonCount(3, 'resumo');
    $processamento->assertJsonStructure([
        'relatorio_carga' => ['id', 'status', 'tipo'],
        'relatorio_carga_id',
    ]);

    expect(Usuario::where('cpf', $cpf)->count())->toBe(3);

    foreach ($vinculos as $vinculo) {
        issue2209AssertLotacao($cpf, $vinculo['matricula'], $vinculo['unidade']);
    }

    $relatorio = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/siape/relatorio-carga-individual', [
            'id' => $processamento->json('relatorio_carga_id'),
        ]);

    $relatorio->assertOk();
    $relatorio->assertJsonPath('success', true);
    $relatorio->assertJsonPath('relatorio.tipo', 'servidor');
    $relatorio->assertJsonPath('relatorio.status', 'sucesso');
    $relatorio->assertJsonCount(3, 'relatorio.secoes');

    expect(collect($processamento->json('resumo'))->pluck('status')->unique()->all())
        ->toBe(['sucesso'])
        ->and($processamento->json('relatorio_carga.status'))->toBe('sucesso');

    $matriculasRelatorio = collect($relatorio->json('relatorio.secoes'))
        ->flatMap(fn(array $secao) => $secao['campos'])
        ->where('campo', 'matriculaSiape')
        ->pluck('registrado_petrvs')
        ->sort()
        ->values()
        ->all();

    expect($matriculasRelatorio)->toBe(['1002209', '2002209', '4002209']);

    $listagem = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/siape/relatorio-carga-individual', [
            'tipo' => 'servidor',
            'chave' => $cpf,
            'limit' => 10,
        ]);

    $listagem->assertOk();
    $listagem->assertJsonPath('success', true);
    $listagem->assertJsonCount(1, 'relatorios');
    $listagem->assertJsonCount(3, 'relatorios.0.secoes');
});

test('issue 2209 - unidade ausente nao interrompe as demais matriculas e gera processamento parcial', function () {
    $cpf = '39053344705';
    Perfil::firstOrCreate(
        ['nivel' => 5],
        ['nome' => 'Participante', 'descricao' => 'Participante']
    );
    $vinculos = [
        ['matricula' => '1002210', 'unidade' => '22101', 'email' => 'existente1@teste.gov.br'],
        ['matricula' => '2002210', 'unidade' => '22102', 'email' => 'existente2@teste.gov.br'],
        ['matricula' => '4002210', 'unidade' => '22103', 'email' => 'ausente4@teste.gov.br'],
    ];

    foreach (array_slice($vinculos, 0, 2) as $vinculo) {
        Unidade::factory()->create([
            'codigo' => $vinculo['unidade'],
            'sigla' => 'U' . $vinculo['unidade'],
            'nome' => 'Unidade ' . $vinculo['unidade'],
        ]);
    }

    issue2209ConfigurarSiape($vinculos);

    $usuarioAutorizado = issue2209UsuarioAutorizado();
    Sanctum::actingAs($usuarioAutorizado);

    $processamento = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/usuario/processar-siape', ['cpf' => $cpf]);

    $processamento->assertOk();
    $processamento->assertJsonPath('success', true);
    $processamento->assertJsonPath('relatorio_carga.status', 'parcial');
    $processamento->assertJsonStructure(['relatorio_carga_id']);

    expect(Usuario::where('cpf', $cpf)->count())->toBe(3)
        ->and(Usuario::where('cpf', $cpf)->where('matricula', '4002210')->exists())->toBeTrue();

    foreach (array_slice($vinculos, 0, 2) as $vinculo) {
        issue2209AssertLotacao($cpf, $vinculo['matricula'], $vinculo['unidade']);
    }

    $relatorio = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/siape/relatorio-carga-individual', [
            'id' => $processamento->json('relatorio_carga_id'),
        ]);

    $relatorio->assertOk();
    $relatorio->assertJsonPath('success', true);
    $relatorio->assertJsonPath('relatorio.status', 'parcial');
    $relatorio->assertJsonCount(3, 'relatorio.secoes');

    $resumo = $processamento->json('resumo');
    expect($resumo)->toHaveCount(3)
        ->and(collect($resumo)->pluck('status')->unique()->all())->toContain('parcial');
});

/** Executa o arquivo da migration com impressões de identificadores sintéticos no banco isolado de teste. */
function issue2683Migration(string $idOrigem, string $cpfManual, string $cpfServidor, string $matricula, string $matriculaDestino): object
{
    $migration = require database_path('migrations/tenant/2026_11_23_120000_consolidar_cadastros_mte_issue_2683.php');
    $classe = $migration::class;
    $impressao = fn (string $valor) => hash('sha256', $idOrigem . '|' . $valor);
    return new $classe($impressao($cpfManual), $impressao($cpfServidor), $impressao($matricula), $impressao($matriculaDestino));
}

function issue2683AplicarNoContextoMte(object $migration): void
{
    $tenantTeste = tenant();
    $contextoMte = clone $tenantTeste;
    $contextoMte->id = 'MTE';
    app()->instance(\Stancl\Tenancy\Contracts\Tenant::class, $contextoMte);
    try {
        $migration->up();
    } finally {
        app()->instance(\Stancl\Tenancy\Contracts\Tenant::class, $tenantTeste);
    }
}

test('issue 2683 - carga individual antes e depois da consolidacao pontual dos cadastros', function () {
    $cpf = '52998224725';
    $cpfManual = '39053344705';
    $matricula = '1002683';
    $email = 'participante2683@example.test';
    Perfil::firstOrCreate(['nivel' => 5], ['nome' => 'Participante', 'descricao' => 'Participante']);
    $unidade = Unidade::factory()->create(['codigo' => '26831', 'sigla' => 'U26831']);
    $manual = Usuario::factory()->create(['cpf' => $cpf, 'matricula' => null, 'email' => $email]);
    $atribuicao = UnidadeIntegranteAtribuicao::factory()->paraUsuarioUnidade($manual->id, $unidade->id)
        ->colaborador()->create();
    $plano = PlanoTrabalho::factory()->create(['usuario_id' => $manual->id, 'criacao_usuario_id' => $manual->id]);
    $controle = issue2209UsuarioAutorizado();
    $planoControle = PlanoTrabalho::factory()->create(['usuario_id' => $controle->id, 'criacao_usuario_id' => $controle->id]);

    $manual->update(['cpf' => $cpfManual]);
    issue2209ConfigurarSiape([['matricula' => $matricula, 'unidade' => $unidade->codigo, 'email' => $email]]);
    Sanctum::actingAs($controle);
    $processar = fn () => $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/usuario/processar-siape', ['cpf' => $cpf])->assertOk();
    $processar()->assertJsonPath('relatorio_carga.status', 'sucesso');
    $correto = Usuario::where('cpf', $cpf)->where('matricula', $matricula)->sole();
    expect($correto->id)->not->toBe($manual->id);

    // As evidências mostram este estado posterior, mas não identificam quem alterou as matrículas.
    $correto->update(['matricula' => $matricula . '9', 'email' => null]);
    $manual->update(['matricula' => $matricula, 'email' => $email]);
    $integranteCorreto = UnidadeIntegrante::where('usuario_id', $correto->id)->where('unidade_id', $unidade->id)->sole();
    UnidadeIntegranteAtribuicao::where('unidade_integrante_id', $integranteCorreto->id)->delete();

    $erros = [];
    app(ExceptionHandler::class)->reportable(function (QueryException $erro) use (&$erros) {
        $erros[] = $erro->errorInfo;
    });
    $falha = $processar();
    expect(collect($erros)->contains(fn (array $erro) => (int) $erro[1] === 1062
        && str_contains($erro[2], 'usuarios_matricula_unique') && str_contains($erro[2], $matricula)))->toBeTrue();
    $relatorio = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/siape/relatorio-carga-individual', ['id' => $falha->json('relatorio_carga_id')])->assertOk();
    $campo = collect($relatorio->json('relatorio.secoes.0.campos'))->firstWhere('campo', 'matriculaSiape');
    expect($campo['status'])->toBe('nao_encontrado')
        ->and($manual->fresh()->matricula)->toBe($matricula)
        ->and($correto->fresh()->matricula)->toBe($matricula . '9');

    $historico = PlanoTrabalho::factory()->create(['usuario_id' => $manual->id, 'criacao_usuario_id' => $manual->id]);
    $historico->delete();
    $documento = Documento::create(['titulo' => 'Termo sintético', 'conteudo' => 'Termo original', 'usuario_id' => $manual->id]);
    session(['unidade_id' => $unidade->id]);
    app(DocumentoService::class)->registrarAssinatura($documento, $manual->id, request());
    $assinatura = DocumentoAssinatura::where('documento_id', $documento->id)->sole();
    $favoritos = fn () => DB::connection('tenant')->table('favoritos');
    $favoritoId = (string) Str::uuid();
    $favoritos()->insert(['id' => $favoritoId, 'usuario_id' => $manual->id, 'config' => '{"origem":true}']);
    $relatorios = DB::connection('tenant')->table('relatorio_geracoes');
    $relatorioId = (string) Str::uuid();
    $relatorios->insert([
        'id' => $relatorioId, 'usuario_id' => $manual->id, 'tipo' => 'teste', 'nome' => 'Teste',
        'status' => 'CONCLUIDA', 'iniciado_em' => now(),
    ]);
    // Ensaio de dados no tenant de teste. A unidade já possui um integrante para cada ID.
    $migration = issue2683Migration($manual->id, $cpfManual, $cpf, $matricula, $matricula . '9');
    $migration->up(); // Tenant de teste com o par exato. A restrição ao MTE impede a execução.
    expect($plano->fresh()->usuario_id)->toBe($manual->id)
        ->and($manual->fresh()->trashed())->toBeFalse();
    $consolidar = fn () => issue2683AplicarNoContextoMte($migration);

    // Introduz um conflito apenas neste savepoint para testar o rollback e repetir a mesma operação.
    $tenant = DB::connection('tenant');
    $tenant->beginTransaction();
    try {
        $favoritos()->insert(['id' => (string) Str::uuid(), 'usuario_id' => $correto->id, 'config' => '{"destino":true}']);
        expect($consolidar)->toThrow(RuntimeException::class, 'Falha de banco na consolidação MTE #2683');
        expect(Usuario::findOrFail($manual->id)->matricula)->toBe($matricula)
            ->and($correto->fresh()->matricula)->toBe($matricula . '9')
            ->and($plano->fresh()->usuario_id)->toBe($manual->id)
            ->and($historico->fresh()->criacao_usuario_id)->toBe($manual->id)
            ->and($documento->fresh()->usuario_id)->toBe($manual->id)
            ->and($atribuicao->fresh()->unidade_integrante_id)->toBe($atribuicao->unidade_integrante_id)
            ->and($favoritos()->where('id', $favoritoId)->value('usuario_id'))->toBe($manual->id);
    } finally {
        $tenant->rollBack();
    }

    $consolidar();
    $consolidar(); // Reexecução após sucesso.
    expect((clone $relatorios)->where('id', $relatorioId)->value('usuario_id'))->toBe($correto->id)
        ->and($historico->fresh()->trashed())->toBeTrue()
        ->and($historico->fresh()->usuario_id)->toBe($correto->id)
        ->and($historico->fresh()->criacao_usuario_id)->toBe($correto->id)
        ->and($documento->fresh()->usuario_id)->toBe($correto->id)
        ->and($assinatura->fresh()->usuario_id)->toBe($manual->id)
        ->and($assinatura->fresh()->assinatura)->toBe($assinatura->assinatura)
        ->and($documento->fresh()->conteudo)->toBe($documento->conteudo)
        ->and($favoritos()->where('id', $favoritoId)->value('usuario_id'))->toBe($correto->id);

    // Inventaria inclusive linhas excluídas e colunas cujo nome não termina em usuario_id.
    $chaves = $tenant->table('information_schema.KEY_COLUMN_USAGE')
        ->whereRaw('TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE()')
        ->where('REFERENCED_TABLE_NAME', 'usuarios')->where('REFERENCED_COLUMN_NAME', 'id')
        ->get(['TABLE_NAME as tabela', 'COLUMN_NAME as coluna']);
    $referenciasOrigem = [];
    foreach ($chaves as $chave) {
        $quantidade = $tenant->table($chave->tabela)->where($chave->coluna, $manual->id)->count();
        if ($quantidade > 0) {
            $referenciasOrigem[$chave->tabela . '.' . $chave->coluna] = $quantidade;
        }
    }
    ksort($referenciasOrigem);
    expect($referenciasOrigem)->toBe(['documentos_assinaturas.usuario_id' => 1, 'unidades_integrantes.usuario_id' => 1]);
    $this->assertSoftDeleted('unidades_integrantes', ['id' => $atribuicao->unidade_integrante_id], 'tenant');

    foreach ([1, 2] as $execucao) {
        $processar()->assertJsonPath('relatorio_carga.status', 'sucesso');
        issue2209AssertLotacao($cpf, $matricula, $unidade->codigo);
        expect(Usuario::where('cpf', $cpf)->sole()->id)->toBe($correto->id)
            ->and($correto->fresh()->email)->toBe($email)
            ->and($plano->fresh()->usuario_id)->toBe($correto->id)
            ->and($plano->fresh()->criacao_usuario_id)->toBe($correto->id)
            ->and(UnidadeIntegranteAtribuicao::findOrFail($atribuicao->id)->unidade_integrante_id)->toBe($integranteCorreto->id)
            ->and($planoControle->fresh()->usuario_id)->toBe($controle->id)
            ->and($planoControle->fresh()->criacao_usuario_id)->toBe($controle->id);
        $this->assertSoftDeleted('usuarios', ['id' => $manual->id, 'matricula' => null], 'tenant');
    }
});

test('issue 2683 - assinatura historica inclui o identificador original do signatario', function () {
    $manual = Usuario::factory()->create();
    $correto = Usuario::factory()->create();
    Sanctum::actingAs($manual);
    $unidade = Unidade::factory()->create();
    session(['unidade_id' => $unidade->id]);
    $documento = Documento::create(['titulo' => 'Documento de teste', 'conteudo' => 'Conteúdo assinado']);
    $servico = app(DocumentoService::class);
    $dataAssinatura = $servico->dataHora();
    $servico->registrarAssinatura($documento, $manual->id, request());
    $assinatura = DocumentoAssinatura::where('documento_id', $documento->id)->sole();
    $hashComUsuario = fn (string $id) => md5($dataAssinatura . $id . $documento->conteudo);
    expect($assinatura->assinatura)->toBe($hashComUsuario($manual->id))
        ->and($assinatura->assinatura)->not->toBe($hashComUsuario($correto->id));
});

test('issue 2683 - exclusao logica isolada mantem a matricula reservada', function () {
    $manual = Usuario::factory()->create(['matricula' => '1002683']);
    $correto = Usuario::factory()->create(['matricula' => '10026839']);
    $manual->delete();

    $this->assertSoftDeleted('usuarios', ['id' => $manual->id, 'matricula' => '1002683'], 'tenant');
    expect(fn () => $correto->update(['matricula' => '1002683']))
        ->toThrow(QueryException::class, 'usuarios_matricula_unique');
    expect($correto->fresh()->matricula)->toBe('10026839');
});

test('issue 2683 - interrompe e registra motivo quando o par de usuarios nao e inequivoco', function (
    string $motivo
) {
    $cpfServidor = '52998224725';
    $cpfManual = '39053344705';
    $matriculaSiape = '1002683';
    $matriculaDestino = '10026839';

    // Um registro mais antigo e sua titularidade não autorizam escolher a origem por idade.
    $terceiro = Usuario::factory()->create(['created_at' => '2020-01-01', 'matricula' => '9002683']);
    $plano = PlanoTrabalho::factory()->create(['usuario_id' => $terceiro->id]);
    if ($motivo !== 'origem_ausente') {
        $origem = Usuario::factory()->create([
            'cpf' => $motivo === 'cpf_origem_divergente' ? '11144477735' : $cpfManual,
            'matricula' => $matriculaSiape,
        ]);
        if ($motivo === 'origem_excluida') {
            $origem->delete();
        }
    }
    if ($motivo !== 'destino_ausente' && $motivo !== 'mesmo_cadastro') {
        $destino = Usuario::factory()->create([
            'cpf' => $cpfServidor,
            'matricula' => $motivo === 'matricula_destino_divergente' ? '8002683' : $matriculaDestino,
        ]);
        if ($motivo === 'destino_excluido') {
            $destino->delete();
        }
        if ($motivo === 'destino_ambiguo') {
            Usuario::factory()->create(['cpf' => $cpfServidor, 'matricula' => '7002683'])->delete();
        }
    }

    $estadoUsuarios = fn () => Usuario::withTrashed()->orderBy('id')->get()->map->getRawOriginal()->all();
    $antes = $estadoUsuarios();
    Log::spy();
    $migration = issue2683Migration(
        $origem->id ?? (string) Str::uuid(),
        $cpfManual, $motivo === 'mesmo_cadastro' ? $cpfManual : $cpfServidor, $matriculaSiape, $matriculaDestino
    );
    $mensagem = match ($motivo) {
        'origem_ausente', 'cpf_origem_divergente' => 'Origem ausente ou CPF de origem divergente.',
        'destino_ausente' => 'Destino ausente.',
        'destino_ambiguo' => 'Destino ausente ou ambíguo, incluindo cadastros excluídos.',
        'destino_excluido', 'mesmo_cadastro' => 'Destino excluído ou igual à origem.',
        default => 'Situação da origem ou matrículas divergentes do chamado.',
    };
    expect(fn () => issue2683AplicarNoContextoMte($migration))->toThrow(DomainException::class, $mensagem);
    Log::shouldHaveReceived('warning')->once()->with('Consolidação MTE #2683 interrompida', ['motivo' => $mensagem]);
    expect($estadoUsuarios())->toBe($antes)
        ->and($plano->fresh()->usuario_id)->toBe($terceiro->id);
})->with([
    'origem_ausente',
    'origem_excluida',
    'cpf_origem_divergente',
    'destino_ausente',
    'destino_ambiguo',
    'destino_excluido',
    'matricula_destino_divergente',
    'mesmo_cadastro',
]);
