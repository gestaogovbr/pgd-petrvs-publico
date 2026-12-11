<?php

declare(strict_types=1);

namespace App\Services\API_PGD;

use App\Exceptions\EnvioNaoAgendadoException;
use App\Models\PlanoEntrega;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Agrupa os agendamentos de envio do Plano de Entregas disparados por alterações
 * em itens filhos (Entregas e Registros de Execução).
 *
 * Sem o agrupamento, cada gravação de entrega agendava um ExportarPlanoEntregaJob
 * (que recarrega o PE com todas as entregas) — operações em lote (clonar PE,
 * sincronizar vínculos/etiquetas, início automático) geravam N jobs por PE.
 *
 * Regra: enquanto houver um envio do PE agendado e ainda NÃO iniciado, novas
 * alterações não agendam outro — o job pendente lê o estado do PE no momento em
 * que é processado, já incluindo essas alterações. O job libera a marca ao iniciar
 * ({@see \App\Jobs\Envio\ExportarPlanoEntregaJob::aoIniciarProcessamento}), antes de
 * ler o PE; alterações posteriores voltam a agendar normalmente.
 */
final class PlanoEntregaEnvioAgrupador
{
    /**
     * Salvaguarda: expira a marca se o job pendente se perder na fila. Com fila
     * acumulada acima disso, novas alterações agendam um envio extra (inofensivo).
     */
    private const TTL_SEGUNDOS = 60;

    /**
     * @param Closure(): ?PlanoEntrega $carregarPlano carregado só quando o envio será de fato agendado
     * @return bool true se um novo envio foi agendado nesta chamada
     */
    public static function agendar(string $tenantId, string $planoEntregaId, Closure $carregarPlano, string $origem = ''): bool
    {
        $chave = self::chave($tenantId, $planoEntregaId);

        if (!Cache::add($chave, true, self::TTL_SEGUNDOS)) {
            return false;
        }

        $agendado = false;

        try {
            $plano = $carregarPlano();

            if ($plano instanceof PlanoEntrega) {
                $agendado = (bool) PlanoEntregaEnvioService::processar($tenantId, $plano, $origem);
            }
        } catch (EnvioNaoAgendadoException $e) {
            Log::info("Envio do Plano de Entregas {$planoEntregaId} não agendado: " . $e->getMessage());
        } finally {
            if (!$agendado) {
                Cache::forget($chave);
            }
        }

        return $agendado;
    }

    public static function liberar(string $tenantId, string $planoEntregaId): void
    {
        Cache::forget(self::chave($tenantId, $planoEntregaId));
    }

    private static function chave(string $tenantId, string $planoEntregaId): string
    {
        return "envio_pgd:pe_pendente:{$tenantId}:{$planoEntregaId}";
    }
}
