<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Migracao;

use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegraValorRegistroExecucao;
use App\V2\PlanoEntrega\Entrega\Support\MetaValorHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * Backfill dos Registros de Execução a partir de `planos_entregas_entregas_progressos`.
 * Usa DB::table de propósito (rotina de migração, sem observers PGD), uma transação por entrega,
 * e é idempotente: entregas que já têm registros na tabela nova são puladas.
 * Snapshots sem informação são descartados e o período deles é absorvido pelo registro seguinte.
 */
final class MigradorRegistrosExecucao
{
    private const CHUNK = 500;

    private const MOTIVO_SNAPSHOT_SEM_INFORMACAO = 'snapshot_sem_informacao';

    private const MOTIVO_REALIZADO_NULO = 'realizado_nulo';

    private const MOTIVO_VALOR_CORTADO = 'valor_cortado';

    /** Contadores para o log final, por motivo. @var array<string, int> */
    private array $descartados = [];

    private int $migrados = 0;

    private int $entregasProcessadas = 0;

    private int $entregasPuladas = 0;

    /**
     * @param  int|null  $limiteEntregas  limite de entregas processadas nesta execução
     *                                   (útil para simular interrupção em testes)
     */
    public function migrar(?int $limiteEntregas = null): void
    {
        $processadasNestaExecucao = 0;

        DB::table('planos_entregas_entregas')
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($entregas) use ($limiteEntregas, &$processadasNestaExecucao): bool {
                foreach ($entregas as $entrega) {
                    if ($limiteEntregas !== null && $processadasNestaExecucao >= $limiteEntregas) {
                        return false;
                    }

                    $this->migrarEntrega($entrega);
                    $processadasNestaExecucao++;
                }

                return true;
            });

        $this->logResumo();
    }

    private function migrarEntrega(object $entrega): void
    {
        $jaTemRegistros = DB::table('planos_entregas_entregas_registros_execucao')
            ->where('plano_entrega_entrega_id', $entrega->id)
            ->exists();

        if ($jaTemRegistros) {
            $this->entregasPuladas++;

            return;
        }

        $tipoIndicador = $this->tipoIndicadorDaEntrega($entrega);

        if ($tipoIndicador === MetaValorHelper::TIPO_QUALITATIVO) {
            $this->entregasPuladas++;

            return;
        }

        $linhas = $this->converterProgressos($entrega, $tipoIndicador);

        DB::transaction(function () use ($linhas): void {
            foreach ($linhas as $linha) {
                DB::table('planos_entregas_entregas_registros_execucao')->insert($linha);
            }
        });

        $this->migrados += count($linhas);
        $this->entregasProcessadas++;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function converterProgressos(object $entrega, string $tipoIndicador): array
    {
        $progressos = DB::table('planos_entregas_entregas_progressos')
            ->where('plano_entrega_entrega_id', $entrega->id)
            ->whereNull('deleted_at')
            ->orderBy('data_progresso')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $mantidos = $this->ultimosPorDia($progressos, $entrega->id);

        $linhas = [];
        $acumuladoAnterior = 0.0;
        $fimAnterior = null;

        foreach ($mantidos as $progresso) {
            $realizado = MetaValorHelper::valorAbsoluto(
                $this->decodificar($progresso->realizado),
                $tipoIndicador,
            );

            $limite = RegraValorRegistroExecucao::VALOR_MAXIMO_COLUNA;

            // Corte no maior valor que a coluna decimal(12,2) do banco aceita.
            if ($this->arredondar($realizado) > $limite) {
                $realizado = $limite;
                $this->descartar(self::MOTIVO_VALOR_CORTADO, 1, $entrega->id);
            }

            // Descartado sem avançar $fimAnterior: o período é absorvido pelo registro seguinte.
            if ($this->arredondar($realizado) === $this->arredondar($acumuladoAnterior) && $this->registroExecucaoVazio($progresso)) {
                $this->descartar(self::MOTIVO_SNAPSHOT_SEM_INFORMACAO, 1, $entrega->id);

                continue;
            }

            $periodoFim = Carbon::parse($progresso->data_progresso)->startOfDay();
            $periodoInicio = ($fimAnterior !== null)
                ? $fimAnterior->copy()->addDay()
                : Carbon::parse($entrega->data_inicio)->startOfDay();

            if ($periodoInicio->gt($periodoFim)) {
                $periodoInicio = $periodoFim->copy();
            }

            $linhas[] = [
                'id' => (string) Uuid::uuid4(),
                'plano_entrega_entrega_id' => $entrega->id,
                'usuario_id' => $progresso->usuario_id,
                'periodo_inicio' => $periodoInicio->toDateString(),
                'periodo_fim' => $periodoFim->toDateString(),
                'realizado_periodo' => $this->arredondar(min($realizado - $acumuladoAnterior, $limite)),
                'acumulado' => $realizado,
                'detalhamento' => $progresso->registro_execucao,
                'created_at' => $progresso->created_at,
                'updated_at' => $progresso->updated_at,
            ];

            $acumuladoAnterior = $realizado;
            $fimAnterior = $periodoFim;
        }

        return $linhas;
    }

    /**
     * @return array<int, object>
     */
    private function ultimosPorDia($progressos, string $entregaId): array
    {
        $porDia = [];

        foreach ($progressos as $progresso) {
            if ($this->realizadoNulo($progresso)) {
                $this->descartar(self::MOTIVO_REALIZADO_NULO, 1, $entregaId);

                continue;
            }

            $porDia[Carbon::parse($progresso->data_progresso)->toDateString()] = $progresso;
        }

        return array_values($porDia);
    }

    private function registroExecucaoVazio(object $progresso): bool
    {
        return $progresso->registro_execucao === null || trim((string) $progresso->registro_execucao) === '';
    }

    private function realizadoNulo(object $progresso): bool
    {
        return $progresso->realizado === null || $progresso->realizado === '' || $progresso->realizado === 'null';
    }

    private function arredondar(float $valor): float
    {
        return round($valor, RegraValorRegistroExecucao::CASAS_DECIMAIS);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodificar(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }

        $decodificado = json_decode($json, true);

        // JSON duplo-escapado (gravado como string no legado): decodifica de novo.
        if (is_string($decodificado)) {
            $decodificado = json_decode($decodificado, true);
        }

        return is_array($decodificado) ? $decodificado : null;
    }

    /** Sem tipo no catálogo, a entrega é tratada como QUALITATIVO (não migrada). */
    private function tipoIndicadorDaEntrega(object $entrega): string
    {
        $tipo = DB::table('entregas')
            ->where('id', $entrega->entrega_id)
            ->value('tipo_indicador');

        return is_string($tipo) && $tipo !== '' ? $tipo : MetaValorHelper::TIPO_QUALITATIVO;
    }

    private function descartar(string $motivo, int $quantidade, string $entregaId): void
    {
        $this->descartados[$motivo] = ($this->descartados[$motivo] ?? 0) + $quantidade;

        Log::info('Migração Registros de Execução: linhas descartadas', [
            'motivo' => $motivo,
            'quantidade' => $quantidade,
            'plano_entrega_entrega_id' => $entregaId,
        ]);
    }

    private function logResumo(): void
    {
        Log::info('Migração Registros de Execução concluída', [
            'registros_migrados' => $this->migrados,
            'entregas_processadas' => $this->entregasProcessadas,
            'entregas_puladas' => $this->entregasPuladas,
            'descartados' => $this->descartados,
        ]);
    }
}
