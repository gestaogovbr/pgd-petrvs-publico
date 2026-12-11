<?php

use App\Models\Usuario;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const TENANT_MTE = 'MTE';

    // SHA-256 do UUID do cadastro manual, separador "|" e valor documentado no chamado.
    // O UUID vincula as quatro conferências ao registro original sem publicar os identificadores.
    public function __construct(
        private readonly string $cpfOrigem = 'd36b2095991487e0ff173cad3c02e41bebff6adb85d30bb9df2c4e3737db20bf',
        private readonly string $cpfDestino = 'bcb2214e3855ab7b4aaf742c72ff1173718333d4f997ea63199ced937e81c12e',
        private readonly string $matriculaOficial = '17bbc7f4879ec1af2be2a0cf4ebcafcff367818f59cd2666884457eed6fbd369',
        private readonly string $matriculaAnteriorDestino = '610f85d6b3682522bae222f402e19ded41061bf11d7f40dfe113a3161c74b28c',
    ) {
    }

    public function up(): void
    {
        if (strtoupper((string) tenant('id')) !== self::TENANT_MTE) {
            return;
        }

        $db = DB::connection('tenant');
        try {
            $alterado = $db->transaction(fn () => $this->consolidar($db));
        } catch (QueryException $erro) {
            // QueryException inclui bindings e dados pessoais na mensagem original.
            $motivo = 'Falha de banco na consolidação MTE #2683';
            Log::error($motivo, ['sqlstate' => $erro->getCode(), 'codigo_banco' => $erro->errorInfo[1] ?? null]);
            throw new RuntimeException($motivo);
        } catch (DomainException $erro) {
            Log::warning('Consolidação MTE #2683 interrompida', ['motivo' => $erro->getMessage()]);
            throw $erro;
        }
        Log::info('Consolidação MTE #2683 verificada', ['alterado' => $alterado]);
    }

    private function consolidar(Connection $db): bool
    {
        $usuarios = $db->table('usuarios');
        $cpfNormalizado = "REPLACE(REPLACE(cpf, '.', ''), '-', '')";
        $id = (clone $usuarios)->whereRaw("SHA2(CONCAT(id, '|', $cpfNormalizado), 256) = ?", [$this->cpfOrigem])->value('id');
        $origem = (clone $usuarios)->where('id', $id)->lockForUpdate()->first();
        if (!$origem || $this->impressao($origem->id, preg_replace('/\D/', '', $origem->cpf)) !== $this->cpfOrigem) {
            throw new DomainException('Origem ausente ou CPF de origem divergente.');
        }

        $cpf = (clone $usuarios)->whereRaw("SHA2(CONCAT(?, '|', $cpfNormalizado), 256) = ?", [$id, $this->cpfDestino])->value('cpf');
        if (!$cpf) {
            throw new DomainException('Destino ausente.');
        }
        $digitos = preg_replace('/\D/', '', $cpf);
        $formatado = preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $digitos);
        $destinos = (clone $usuarios)->whereIn('cpf', [$digitos, $formatado])->lockForUpdate()->get();
        if ($destinos->count() !== 1) {
            throw new DomainException('Destino ausente ou ambíguo, incluindo cadastros excluídos.');
        }
        $destino = $destinos->sole();
        if ($destino->deleted_at || $destino->id === $id) {
            throw new DomainException('Destino excluído ou igual à origem.');
        }
        $matriculaDestino = $this->impressao($id, (string) $destino->matricula);
        if ($origem->deleted_at && $origem->matricula === null && $origem->email === null && $matriculaDestino === $this->matriculaOficial) {
            foreach ($this->referenciasTransferiveis($db) as [$tabela, $coluna]) {
                if ($db->table($tabela)->where($coluna, $id)->exists()) {
                    throw new DomainException("Origem já excluída possui vínculos em $tabela.");
                }
            }
            if ($db->table('unidades_integrantes')->where('usuario_id', $id)->whereNull('deleted_at')->exists()) {
                throw new DomainException('Origem já excluída possui vínculo ativo de unidade.');
            }
            return false;
        }
        if ($origem->deleted_at || $this->impressao($id, (string) $origem->matricula) !== $this->matriculaOficial
            || $matriculaDestino !== $this->matriculaAnteriorDestino) {
            throw new DomainException('Situação da origem ou matrículas divergentes do chamado.');
        }
        if ($origem->email && $destino->email && strcasecmp($origem->email, $destino->email) !== 0) {
            throw new DomainException('Os dois cadastros possuem e-mails distintos.');
        }

        $email = $destino->email ?? $origem->email;
        if (!$email) {
            // A carga que falhou pode já ter liberado o e-mail da origem antes do INSERT.
            $emails = $db->table('integracao_servidores')->whereIn('cpf', [$digitos, $formatado])
                ->where('matriculasiape', $origem->matricula)->whereNull('deleted_at')
                ->whereNotNull('emailfuncional')->where('emailfuncional', '<>', '')
                ->distinct()->pluck('emailfuncional');
            if ($emails->count() !== 1) {
                throw new DomainException('E-mail funcional ausente ou ambíguo para o vínculo SIAPE.');
            }
            $email = $emails->sole();
        }

        $this->transferirUnidades($db, $id, $destino->id);

        foreach ($this->referenciasTransferiveis($db) as [$tabela, $coluna]) {
            $db->table($tabela)->where($coluna, $id)->update([$coluna => $destino->id]);
        }

        // O mutator de Usuario ignora matrícula nula. Libera a chave antes de salvar o destino.
        (clone $usuarios)->where('id', $id)->update(['email' => null, 'matricula' => null]);
        $usuarioDestino = Usuario::on($db->getName())->findOrFail($destino->id);
        $usuarioDestino->email = $email;
        $usuarioDestino->matricula = $origem->matricula;
        if (!$usuarioDestino->save()) {
            throw new DomainException('Não foi possível salvar o cadastro de destino.');
        }

        $agora = now();
        (clone $usuarios)->where('id', $id)->update(['deleted_at' => $agora, 'updated_at' => $agora]);
        return true;
    }

    /** @return iterable<array{string, string}> */
    private function referenciasTransferiveis(Connection $db): iterable
    {
        // Assinaturas incorporam o ID ao hash. Auditorias, snapshots e credenciais
        // polimórficas mantêm a identidade histórica da origem.
        $referencias = $db->table('information_schema.KEY_COLUMN_USAGE')
            ->whereRaw('TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE()')
            ->where('REFERENCED_TABLE_NAME', 'usuarios')->where('REFERENCED_COLUMN_NAME', 'id')
            ->whereNotIn('TABLE_NAME', ['documentos_assinaturas', 'unidades_integrantes'])
            ->orderBy('TABLE_NAME')->orderBy('COLUMN_NAME')
            ->get(['TABLE_NAME as tabela', 'COLUMN_NAME as coluna']);
        foreach ($referencias as $referencia) {
            yield [$referencia->tabela, $referencia->coluna];
        }

        // Referências operacionais sem constraint no schema do tenant.
        yield ['relatorio_geracoes', 'usuario_id'];
        yield ['cargas_individuais_siape_relatorios', 'solicitante_id'];
    }

    private function impressao(string $id, string $valor): string
    {
        return hash('sha256', $id . '|' . $valor);
    }

    private function transferirUnidades(Connection $db, string $origem, string $destino): void
    {
        $integrantes = $db->table('unidades_integrantes');
        $atribuicoes = $db->table('unidades_integrantes_atribuicoes');
        foreach ((clone $integrantes)->where('usuario_id', $origem)->lockForUpdate()->get() as $anterior) {
            $atual = (clone $integrantes)->where('usuario_id', $destino)->where('unidade_id', $anterior->unidade_id)->lockForUpdate()->first();
            if (!$atual) {
                (clone $integrantes)->where('id', $anterior->id)->update(['usuario_id' => $destino]);
                continue;
            }
            if ($anterior->deleted_at) {
                continue; // Vínculo histórico. Reativá-lo concederia atribuições antigas.
            }
            if ($atual->deleted_at && (clone $atribuicoes)->where('unidade_integrante_id', $atual->id)->whereNull('deleted_at')->exists()) {
                throw new DomainException('Integrante de destino excluído possui atribuições ativas.');
            }
            (clone $integrantes)->where('id', $atual->id)->update(['deleted_at' => null]);
            foreach ((clone $atribuicoes)->where('unidade_integrante_id', $anterior->id)->lockForUpdate()->get() as $papel) {
                $duplicada = !$papel->deleted_at && (clone $atribuicoes)->where('unidade_integrante_id', $atual->id)
                    ->where('atribuicao', $papel->atribuicao)->whereNull('deleted_at')->exists();
                (clone $atribuicoes)->where('id', $papel->id)->update([
                    'unidade_integrante_id' => $atual->id,
                    'deleted_at' => $duplicada ? now() : $papel->deleted_at,
                ]);
            }
            (clone $integrantes)->where('id', $anterior->id)->update(['deleted_at' => now()]);
        }
    }

    public function down(): void
    {
        // Após a fusão, os vínculos transferidos e os criados no destino são indistinguíveis.
    }
};
