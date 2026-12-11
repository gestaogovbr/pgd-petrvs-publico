<?php

namespace Tests\IntegrationTenant\Repository;

use App\Models\Avaliacao;
use App\Models\PlanoEntrega;
use App\Models\TipoAvaliacao;
use App\Models\TipoAvaliacaoNota;
use App\Models\Usuario;
use App\Repository\AvaliacaoRepository;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

class AvaliacaoRepositoryTest extends DatabaseTenantTestCase
{
    private AvaliacaoRepository $repository;
    private TipoAvaliacao $tipoAvaliacao;
    private TipoAvaliacaoNota $nota;
    private PlanoEntrega $plano;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();

        $this->repository = app(AvaliacaoRepository::class);
        $this->tipoAvaliacao = TipoAvaliacao::factory()->create();
        $this->nota = new TipoAvaliacaoNota();
        $this->nota->id = Str::uuid()->toString();
        $this->nota->forceFill([
            'tipo_avaliacao_id' => $this->tipoAvaliacao->id,
            'sequencia' => 1,
            'nota' => 'Adequado',
            'descricao' => 'Adequado',
            'pergunta' => '',
            'aprova' => 1,
            'justifica' => 0,
            'icone' => 'fa-smile',
            'cor' => '#1351b4',
        ]);
        $this->nota->save();
        $this->plano = PlanoEntrega::withoutEvents(fn () => PlanoEntrega::factory()->create());
    }

    /**
     * @param array<string, mixed> $attrs
     */
    private function criarAvaliacao(string $planoEntregaId, string $dataAvaliacao, array $attrs = []): Avaliacao
    {
        $avaliacao = new Avaliacao();
        $avaliacao->id = Str::uuid()->toString();
        $avaliacao->forceFill(array_merge([
            'nota' => 'Adequado',
            'data_avaliacao' => $dataAvaliacao,
            'justificativas' => [],
            'avaliador_id' => Usuario::factory()->create()->id,
            'plano_entrega_id' => $planoEntregaId,
            'tipo_avaliacao_id' => $this->tipoAvaliacao->id,
            'tipo_avaliacao_nota_id' => $this->nota->id,
        ], $attrs));
        $avaliacao->saveQuietly();

        return $avaliacao;
    }

    public function testFindAllByPlanoEntregaIncluiCanceladasEmOrdemCronologica(): void
    {
        $master = Usuario::factory()->create(['nome' => 'Adm Master']);
        $cancelada = $this->criarAvaliacao($this->plano->id, '2026-10-28 10:00:00', [
            'cancelada_em' => '2026-10-29 17:00:00',
            'cancelada_por_id' => $master->id,
            'justificativa_cancelamento' => 'xpto',
        ]);
        $vigente = $this->criarAvaliacao($this->plano->id, '2026-10-30 09:00:00');

        $outroPlano = PlanoEntrega::withoutEvents(fn () => PlanoEntrega::factory()->create());
        $this->criarAvaliacao($outroPlano->id, '2026-10-28 11:00:00');

        $avaliacoes = $this->repository->findAllByPlanoEntrega($this->plano->id);

        $this->assertSame(
            [(string) $cancelada->id, (string) $vigente->id],
            $avaliacoes->pluck('id')->map(fn ($id) => (string) $id)->all(),
        );
        $this->assertTrue($avaliacoes[0]->relationLoaded('avaliador'));
        $this->assertTrue($avaliacoes[0]->relationLoaded('canceladaPor'));
        $this->assertSame('Adm Master', $avaliacoes[0]->canceladaPor?->nome_exibicao);
        $this->assertNull($avaliacoes[1]->canceladaPor);
    }

    public function testFindAllByPlanoEntregaIgnoraExcluidas(): void
    {
        $excluida = $this->criarAvaliacao($this->plano->id, '2026-10-28 10:00:00');
        $excluida->deleteQuietly();

        $this->assertCount(0, $this->repository->findAllByPlanoEntrega($this->plano->id));
    }
}
