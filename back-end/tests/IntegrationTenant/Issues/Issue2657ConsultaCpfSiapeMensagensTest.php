<?php

use App\Enums\ConsultaCpfSiapeCodigo;
use App\Models\Usuario;
use App\Services\Siape\BuscarDados\BuscarDadosSiapeServidor;
use App\Services\UsuarioService;
use App\Services\Siape\MensagemConsultaServidorSiape;
use Laravel\Sanctum\Sanctum;

// Substitui apenas a construção do adaptador externo; consulta, controller e banco são reais.
class Issue2657UsuarioService extends UsuarioService
{
    public BuscarDadosSiapeServidor $respostaSiape;

    protected function inicializaSiape($method): void
    {
        $this->configIntegracaoSiape = config('integracao.siape');
        $this->siapeClassBuscaDados = $this->respostaSiape;
    }
}

beforeEach(function (): void {
    config()->set('integracao.siape', [
        'codOrgao' => '20000',
        'siglaSistema' => 'TESTE',
        'nomeSistema' => 'SISTEMA TESTE',
        'senha' => 'senha-sintetica',
        'parmExistPag' => 'S',
        'parmTipoVinculo' => '1',
        'cpf' => '00000000000',
        'url' => 'https://siape.test',
        'conectagov_chave' => 'chave-sintetica',
        'conectagov_senha' => 'senha-sintetica',
    ]);

    $this->siape = Mockery::mock(BuscarDadosSiapeServidor::class);
    $this->siape->shouldReceive('consultaDadosFuncionais')
        ->once()->andReturn('requisicao-funcional-sintetica');
    $this->siape->shouldNotReceive('consultaDadosPessoais');

    $service = new Issue2657UsuarioService();
    $service->respostaSiape = $this->siape;
    app()->instance(UsuarioService::class, $service);

    Sanctum::actingAs(Usuario::factory()->create());
});

test('issue 2657 - falha tecnica na consulta tem codigo distinto de CPF nao localizado e mensagem utilizavel', function (Throwable $falha): void {
    $this->siape->shouldReceive('buscaSincrona')
        ->once()->with('requisicao-funcional-sintetica')->andThrow($falha);

    $response = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/usuario/consultar-cpf-siape', ['cpf' => '52998224725']);

    $response->assertBadRequest()
        ->assertJsonPath('success', false)
        ->assertJsonPath('codigo', ConsultaCpfSiapeCodigo::FALHA_COMUNICACAO->value)
        ->assertJsonMissingPath('pessoais')
        ->assertJsonMissingPath('funcionais');

    expect($response->json('message'))->toBeString()->not->toBeEmpty();
})->with([
    'indisponibilidade externa' => fn () => new RuntimeException('Transporte SIAPE sintético indisponível'),
    'excecao sem diagnostico' => fn () => new RuntimeException(),
    'erro de tipagem interno' => fn () => new TypeError('Adaptador sintético recebeu null em vez de objeto'),
]);

test('issue 2657 - ausencia funcional no SOAP preserva orientacao de negocio em vez de falha tecnica', function (): void {
    $xml = <<<'XML'
    <soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
        <soap:Body>
            <soap:Fault>
                <faultcode>0002</faultcode>
                <faultstring>Não existem dados para consulta</faultstring>
            </soap:Fault>
        </soap:Body>
    </soap:Envelope>
    XML;

    $this->siape->shouldReceive('buscaSincrona')
        ->once()->with('requisicao-funcional-sintetica')->andReturn($xml);
    $this->siape->shouldReceive('prepareResponseXml')
        ->once()->with($xml)->andReturn(new SimpleXMLElement($xml));

    $response = $this->withHeader('X-ENTIDADE', $this->tenantId)
        ->postJson('/api/usuario/consultar-cpf-siape', ['cpf' => '52998224725']);

    $response->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('codigo', ConsultaCpfSiapeCodigo::NAO_LOCALIZADO->value)
        ->assertJsonPath('message', MensagemConsultaServidorSiape::DADOS_FUNCIONAIS_AUSENTES);
});

// TODO issue 2657: RN01 e a apresentação de RN02/RN03 exigem testes frontend.
// O contrato atual não define campo separado para diagnóstico técnico; não impor
// um novo formato HTTP antes da decisão sobre sua apresentação e autorização.
