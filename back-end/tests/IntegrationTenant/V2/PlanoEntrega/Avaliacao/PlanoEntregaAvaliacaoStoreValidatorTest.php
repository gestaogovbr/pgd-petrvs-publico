<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega\Avaliacao;

use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\Programa;
use App\Models\TipoAvaliacao;
use App\Models\TipoAvaliacaoNota;
use App\Models\Unidade;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoStoreDTO;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoStoreValidator;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

class PlanoEntregaAvaliacaoStoreValidatorTest extends DatabaseTenantTestCase
{
    private PlanoEntregaAvaliacaoStoreValidator $validator;
    private PlanoEntrega $plano;
    private TipoAvaliacaoNota $notaAprova;
    private TipoAvaliacaoNota $notaNaoAprova;

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = new PlanoEntregaAvaliacaoStoreValidator(new PlanoEntregaStatusPolicy());

        $tipoAvaliacao = TipoAvaliacao::factory()->create();

        // Adequado: aprova, sem exigir justificativa
        $this->notaAprova = $this->criarNota($tipoAvaliacao->id, 'Adequado', aprova: true, justifica: false);
        // Inadequado: NAO aprova e justifica=0 (como no seed do PE) -> Art. 22, IV exige justificativa
        $this->notaNaoAprova = $this->criarNota($tipoAvaliacao->id, 'Inadequado', aprova: false, justifica: false);

        $unidade = Unidade::factory()->create();
        $programa = Programa::factory()->create(['unidade_id' => $unidade->id]);
        // O ProgramaFactory força o tipo_avaliacao no making; fixamos o nosso após criar.
        $programa->tipo_avaliacao_plano_entrega_id = $tipoAvaliacao->id;
        $programa->save();

        $this->plano = PlanoEntrega::factory()->create([
            'unidade_id' => $unidade->id,
            'programa_id' => $programa->id,
            'status' => 'CONCLUIDO',
        ]);
    }

    private function criarNota(string $tipoAvaliacaoId, string $nota, bool $aprova, bool $justifica): TipoAvaliacaoNota
    {
        $model = new TipoAvaliacaoNota();
        $model->id = Str::uuid();
        $model->forceFill([
            'tipo_avaliacao_id' => $tipoAvaliacaoId,
            'sequencia' => $aprova ? 3 : 4,
            'nota' => $nota,
            'descricao' => $nota,
            'pergunta' => '',
            'aprova' => $aprova ? 1 : 0,
            'justifica' => $justifica ? 1 : 0,
            'icone' => 'fa-smile',
            'cor' => '#1351b4',
        ]);
        $model->save();

        return $model;
    }

    private function dto(TipoAvaliacaoNota $nota, ?string $justificativa): PlanoEntregaAvaliacaoStoreDTO
    {
        return new PlanoEntregaAvaliacaoStoreDTO(
            planoEntregaId: $this->plano->id,
            avaliadorId: 'chefe',
            tipoAvaliacaoNotaId: $nota->id,
            justificativa: $justificativa,
        );
    }

    public function test_nota_que_nao_aprova_exige_justificativa_mesmo_com_justifica_zero(): void
    {
        $this->expectException(ValidateException::class);
        $this->validator->validarNota($this->plano, $this->dto($this->notaNaoAprova, null));
    }

    public function test_nota_que_nao_aprova_passa_com_justificativa(): void
    {
        $nota = $this->validator->validarNota($this->plano, $this->dto($this->notaNaoAprova, 'Metas nao atingidas por X.'));
        $this->assertSame((string) $this->notaNaoAprova->id, (string) $nota->id);
    }

    public function test_nota_que_aprova_nao_exige_justificativa(): void
    {
        $nota = $this->validator->validarNota($this->plano, $this->dto($this->notaAprova, null));
        $this->assertSame((string) $this->notaAprova->id, (string) $nota->id);
    }
}
