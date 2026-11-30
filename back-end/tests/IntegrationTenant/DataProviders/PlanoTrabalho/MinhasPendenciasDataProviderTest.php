<?php

use App\Enums\StatusEnum;
use App\Models\Documento;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoConsolidacao;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMeuRegistroExecucaoDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAssinaturaDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAvaliacaoDataProvider;
use App\V2\PlanoTrabalho\DataProviders\MinhasPendenciasDataProvider;

function planoComRegistroAtrasado(string $usuarioId, string $unidadeId): PlanoTrabalho
{
    $programa = Programa::factory()->create(['dias_tolerancia_consolidacao' => 0]);

    $plano = PlanoTrabalho::factory()->ativo()->create([
        'usuario_id' => $usuarioId,
        'unidade_id' => $unidadeId,
        'programa_id' => $programa->id,
    ]);

    PlanoTrabalhoConsolidacao::factory()->create([
        'plano_trabalho_id' => $plano->id,
        'status' => StatusEnum::INCLUIDO->value,
        'data_fim' => now()->subDays(10)->toDateString(),
    ]);

    return $plano;
}

function planoAguardandoAvaliacaoDoChefe(string $usuarioId, string $unidadeId): PlanoTrabalho
{
    $plano = PlanoTrabalho::factory()->ativo()->create([
        'usuario_id' => $usuarioId,
        'unidade_id' => $unidadeId,
        'data_arquivamento' => null,
    ]);

    PlanoTrabalhoConsolidacao::factory()->create([
        'plano_trabalho_id' => $plano->id,
        'status' => StatusEnum::CONCLUIDO->value,
    ]);

    return $plano;
}

beforeEach(function () {
    $this->provider = app(MinhasPendenciasDataProvider::class);
    $this->assinatura = app(AguardandoMinhaAssinaturaDataProvider::class);
    $this->avaliacao = app(AguardandoMinhaAvaliacaoDataProvider::class);
    $this->registro = app(AguardandoMeuRegistroExecucaoDataProvider::class);

    $this->unidade = Unidade::factory()->create();
    $this->chefe = Usuario::factory()->create();
    $this->participante = Usuario::factory()->create();

    UnidadeIntegranteAtribuicao::factory()
        ->gestorSubstituto()
        ->paraUsuarioUnidade($this->chefe->id, $this->unidade->id)
        ->create();
});

describe('MinhasPendenciasDataProvider', function () {

    test('une os planos das três pendências contabilizadas na home, sem duplicar', function () {
        $registro = planoComRegistroAtrasado($this->chefe->id, $this->unidade->id);
        $avaliacao = planoAguardandoAvaliacaoDoChefe($this->participante->id, $this->unidade->id);

        $esperado = array_values(array_unique(array_merge(
            $this->assinatura->ids($this->chefe->id),
            $this->avaliacao->ids($this->chefe->id),
            $this->registro->ids($this->chefe->id),
        )));

        $page = $this->provider->buscar($this->chefe->id);

        expect($page->total())->toBe(count($esperado))
            ->and($esperado)->toContain($registro->id, $avaliacao->id)
            ->and(collect($page->items())->pluck('id')->sort()->values()->all())
            ->toBe(collect($esperado)->sort()->values()->all());
    });

    test('não inclui plano sem pendência para o usuário', function () {
        $outro = Usuario::factory()->create();
        $alheio = planoComRegistroAtrasado($outro->id, $this->unidade->id);

        $ids = collect($this->provider->buscar($this->chefe->id)->items())->pluck('id');

        expect($ids)->not->toContain($alheio->id);
    });

    test('retorna vazio quando o usuário não tem pendência', function () {
        expect($this->provider->buscar($this->chefe->id)->total())->toBe(0);
    });

    test('participante sem unidade gerenciada só lista registro de execução em atraso', function () {
        $registro = planoComRegistroAtrasado($this->participante->id, $this->unidade->id);

        $documento = Documento::create([
            'titulo' => 'TCR',
            'tipo' => 'HTML',
            'especie' => 'TCR',
            'status' => 'GERADO',
            'usuario_id' => $this->participante->id,
        ]);

        $assinatura = PlanoTrabalho::factory()->create([
            'usuario_id' => $this->participante->id,
            'unidade_id' => $this->unidade->id,
            'status' => StatusEnum::AGUARDANDO_ASSINATURA->value,
            'documento_id' => $documento->id,
        ]);

        $ids = $this->provider->ids($this->participante->id);

        expect($this->assinatura->ids($this->participante->id))->toContain($assinatura->id)
            ->and($ids)->toContain($registro->id)
            ->and($ids)->not->toContain($assinatura->id);
    });

    test('restringe as pendências à unidade da sessão', function () {
        $outra = Unidade::factory()->create();
        $naSessao = planoComRegistroAtrasado($this->participante->id, $this->unidade->id);
        $fora = planoComRegistroAtrasado($this->participante->id, $outra->id);

        $ids = $this->provider->ids($this->participante->id, [$this->unidade->id]);

        expect($ids)->toContain($naSessao->id)
            ->and($ids)->not->toContain($fora->id)
            ->and($this->provider->ids($this->participante->id))->toContain($naSessao->id, $fora->id);
    });

    test('inclui contadores de avaliação para a listagem exibir a etiqueta Aguardando Avaliação', function () {
        $avaliacao = planoAguardandoAvaliacaoDoChefe($this->participante->id, $this->unidade->id);

        $item = collect($this->provider->buscar($this->chefe->id)->items())
            ->firstWhere('id', $avaliacao->id);

        expect($item)->not->toBeNull()
            ->and((int) $item->aguardando_avaliacao)->toBe(1)
            ->and((int) $item->aguardando_reavaliacao)->toBe(0)
            ->and((int) $item->reavaliado)->toBe(0);
    });
});
