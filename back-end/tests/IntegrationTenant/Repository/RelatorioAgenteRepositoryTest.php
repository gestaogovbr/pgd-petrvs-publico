<?php

use App\Enums\PerfilEnum;
use App\Models\Perfil;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoEntrega;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\Enums\StatusEnum;
use App\DTOs\RelatorioAgente\RelatorioAgenteFiltersDTO;
use App\DTOs\RelatorioAgente\RelatorioAgenteQueryDTO;
use App\Repository\RelatorioAgente\Eloquent\EloquentRelatorioAgenteReadRepository;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    Bus::fake();
    $this->repository = app(EloquentRelatorioAgenteReadRepository::class);
    $this->perfil = Perfil::factory()->create(['nome' => 'Perfil Participante']);
    $this->unidade = Unidade::factory()->create();

    // Helper para criar usuário lotado na unidade
    $this->criarUsuarioLotado = function (array $attrs = []) {
        $usuario = Usuario::factory()->create(array_merge([
            'perfil_id' => $this->perfil->id,
            'situacao_siape' => 'ATIVO',
            'participa_pgd' => 'sim',
        ], $attrs));

        $integrante = UnidadeIntegrante::create([
            'id' => \Illuminate\Support\Str::uuid()->toString(),
            'unidade_id' => $this->unidade->id,
            'usuario_id' => $usuario->id,
        ]);

        UnidadeIntegranteAtribuicao::create([
            'id' => \Illuminate\Support\Str::uuid()->toString(),
            'unidade_integrante_id' => $integrante->id,
            'atribuicao' => 'LOTADO',
        ]);

        return $usuario;
    };
});

function queryAgente(array $filters, int $page = 1, int $limit = 10): array
{
    return test()->repository->query(new RelatorioAgenteQueryDTO(
        filters: RelatorioAgenteFiltersDTO::fromArray($filters),
        page: $page,
        limit: $limit,
    ));
}

test('filtro situacao ATIVO exclui usuários com participa_pgd não', function () {
    $ativo = ($this->criarUsuarioLotado)(['participa_pgd' => 'sim', 'situacao_siape' => 'ATIVO']);
    $inativo = ($this->criarUsuarioLotado)(['participa_pgd' => 'não', 'situacao_siape' => 'ATIVO']);

    $result = queryAgente(['unidade_id' => $this->unidade->id, 'situacao' => 'ATIVO']);

    $ids = $result['rows']->pluck('id')->toArray();

    expect($ids)->toContain($ativo->id);
    expect($ids)->not->toContain($inativo->id);
});

test('filtro situacao INATIVO retorna usuários com participa_pgd não', function () {
    $ativo = ($this->criarUsuarioLotado)(['participa_pgd' => 'sim', 'situacao_siape' => 'ATIVO']);
    $inativo = ($this->criarUsuarioLotado)(['participa_pgd' => 'não', 'situacao_siape' => 'ATIVO']);

    $result = queryAgente(['unidade_id' => $this->unidade->id, 'situacao' => 'INATIVO']);

    $ids = $result['rows']->pluck('id')->toArray();

    expect($ids)->toContain($inativo->id);
    expect($ids)->not->toContain($ativo->id);
});

test('retorna nome_exibicao com nome social quando disponível', function () {
    $usuario = ($this->criarUsuarioLotado)([
        'nome' => 'João da Silva',
        'nome_social' => 'Maria Silva',
    ]);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);

    $row = $result['rows']->firstWhere('id', $usuario->id);

    expect($row->nome_exibicao)->toBe('Maria Silva');
});

test('retorna nome_exibicao com nome quando não há nome social', function () {
    $usuario = ($this->criarUsuarioLotado)([
        'nome' => 'João da Silva',
        'nome_social' => null,
    ]);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);

    $row = $result['rows']->firstWhere('id', $usuario->id);

    expect($row->nome_exibicao)->toBe('João da Silva');
});

test('retorna plano de trabalho do dia quando vigência inclui data atual', function () {
    $usuario = ($this->criarUsuarioLotado)();
    $hoje = now()->toDateString();

    $plano = PlanoTrabalho::factory()->create([
        'usuario_id' => $usuario->id,
        'unidade_id' => $this->unidade->id,
        'modalidade_pgd' => 'parcial',
        'status' => StatusEnum::ATIVO->value,
        'data_inicio' => now()->subMonth()->toDateString(),
        'data_fim' => now()->addMonth()->toDateString(),
    ]);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);

    $row = $result['rows']->firstWhere('id', $usuario->id);

    expect($row->plano_trabalho_id)->toBe($plano->id)
        ->and($row->plano_trabalho_numero)->toBe($plano->numero)
        ->and($row->plano_trabalho_status)->toBe('ATIVO');
});

test('não retorna plano de trabalho quando vigência não inclui data atual', function () {
    $usuario = ($this->criarUsuarioLotado)();

    PlanoTrabalho::factory()->create([
        'usuario_id' => $usuario->id,
        'unidade_id' => $this->unidade->id,
        'modalidade_pgd' => 'parcial',
        'status' => StatusEnum::ATIVO->value,
        'data_inicio' => '2024-01-01',
        'data_fim' => '2024-06-30',
    ]);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);

    $row = $result['rows']->firstWhere('id', $usuario->id);

    expect($row->plano_trabalho_id)->toBeNull();
});

test('retorna participantePGD Sim para quem participa_pgd é sim', function () {
    $usuario = ($this->criarUsuarioLotado)(['participa_pgd' => 'sim']);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);

    $row = $result['rows']->firstWhere('id', $usuario->id);

    expect($row->participantePGD)->toBe('Sim');
});

test('filtro participantePGD Sim exclui quem não participa do PGD', function () {
    $participante = ($this->criarUsuarioLotado)(['participa_pgd' => 'sim']);
    $naoParticipante = ($this->criarUsuarioLotado)(['participa_pgd' => 'não']);

    $result = queryAgente(['unidade_id' => $this->unidade->id, 'participantePGD' => 'Sim']);

    $ids = $result['rows']->pluck('id')->toArray();

    expect($ids)->toContain($participante->id);
    expect($ids)->not->toContain($naoParticipante->id);
});

test('filtro participantePGD Não exclui quem participa do PGD', function () {
    $participante = ($this->criarUsuarioLotado)(['participa_pgd' => 'sim']);
    $naoParticipante = ($this->criarUsuarioLotado)(['participa_pgd' => 'não']);

    $result = queryAgente(['unidade_id' => $this->unidade->id, 'participantePGD' => 'Não']);

    $ids = $result['rows']->pluck('id')->toArray();

    expect($ids)->toContain($naoParticipante->id);
    expect($ids)->not->toContain($participante->id);
});

test('retorna participantePGD Não para quem participa_pgd é não', function () {
    $usuario = ($this->criarUsuarioLotado)(['participa_pgd' => 'não']);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);

    $row = $result['rows']->firstWhere('id', $usuario->id);

    expect($row->participantePGD)->toBe('Não');
});

test('compara modalidade SouGov e Petrvs por valor normalizado usando PT do dia', function () {
    $usuario = ($this->criarUsuarioLotado)([
        'modalidade_pgd' => 'Teletrabalho Parcial',
        'participa_pgd' => 'sim',
        'situacao_siape' => 'ATIVO',
    ]);

    PlanoTrabalho::factory()->create([
        'usuario_id' => $usuario->id,
        'unidade_id' => $this->unidade->id,
        'modalidade_pgd' => 'parcial',
        'status' => StatusEnum::ATIVO->value,
        'data_inicio' => now()->subMonth()->toDateString(),
        'data_fim' => now()->addMonth()->toDateString(),
    ]);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);

    $row = $result['rows']->firstWhere('id', $usuario->id);

    expect($row)->not->toBeNull()
        ->and($row->comparacaoSouGovPetrvs)->toBe('IGUAL');
});

test('filtro por usuario_id retorna apenas o usuário especificado', function () {
    $usuario1 = ($this->criarUsuarioLotado)();
    $usuario2 = ($this->criarUsuarioLotado)();

    $result = queryAgente(['unidade_id' => $this->unidade->id, 'usuario_id' => $usuario1->id]);

    $ids = $result['rows']->pluck('id')->toArray();

    expect($ids)->toContain($usuario1->id)
        ->and($ids)->not->toContain($usuario2->id);
});

test('filtro por plano_entrega_entrega_id exclui participante cujo único PT está CANCELADO', function () {
    $usuarioAtivo = ($this->criarUsuarioLotado)();
    $usuarioCancelado = ($this->criarUsuarioLotado)();

    $entrega = PlanoEntregaEntrega::factory()->create(['unidade_id' => $this->unidade->id]);

    $planoAtivo = PlanoTrabalho::factory()->ativo()->create([
        'usuario_id' => $usuarioAtivo->id,
        'unidade_id' => $this->unidade->id,
    ]);
    $planoCancelado = PlanoTrabalho::factory()->create([
        'usuario_id' => $usuarioCancelado->id,
        'unidade_id' => $this->unidade->id,
        'status' => StatusEnum::CANCELADO->value,
    ]);

    PlanoTrabalhoEntrega::factory()->create([
        'plano_trabalho_id' => $planoAtivo->id,
        'plano_entrega_entrega_id' => $entrega->id,
    ]);
    PlanoTrabalhoEntrega::factory()->create([
        'plano_trabalho_id' => $planoCancelado->id,
        'plano_entrega_entrega_id' => $entrega->id,
    ]);

    $result = queryAgente([
        'unidade_id' => $this->unidade->id,
        'plano_entrega_entrega_id' => $entrega->id,
    ]);

    $ids = $result['rows']->pluck('id')->toArray();

    expect($ids)->toContain($usuarioAtivo->id)
        ->and($ids)->not->toContain($usuarioCancelado->id);
});

test('desenvolvedor participante do PGD entra no relatório e quem não participa fica de fora', function () {
    $participante = ($this->criarUsuarioLotado)();
    $perfilDesenvolvedor = Perfil::factory()->create([
        'nome' => 'Perfil Desenvolvedor',
        'nivel' => PerfilEnum::DESENVOLVEDOR->value,
    ]);
    $desenvolvedorParticipante = ($this->criarUsuarioLotado)([
        'perfil_id' => $perfilDesenvolvedor->id,
        'participa_pgd' => 'sim',
    ]);
    $desenvolvedorFora = ($this->criarUsuarioLotado)([
        'perfil_id' => $perfilDesenvolvedor->id,
        'participa_pgd' => 'não',
    ]);

    $result = queryAgente(['unidade_id' => $this->unidade->id]);
    $ids = $result['rows']->pluck('id')->toArray();

    expect($ids)->toContain($participante->id)
        ->and($ids)->toContain($desenvolvedorParticipante->id)
        ->and($ids)->not->toContain($desenvolvedorFora->id);
});
