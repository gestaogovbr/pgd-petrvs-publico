<?php

namespace App\Services\API_PGD\Builder;

use App\Exceptions\EnvioNaoAgendadoException;
use App\Jobs\Envio\ExportarPlanoEntregaJob;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;

// classe responsavel por construir o job de envio do PE
class PlanoEntregaEnvioJobBuilder
{
    public static function make($tenantId, PlanoEntrega $planoEntrega, string $origem = '')
    {
        // PlanoEntrega precisa ter lotação, plano de trabalho e data de assinatura para exportação
        // Status primeiro: é a verificação barata e a mais comum de falhar (PE em
        // elaboração) — evita carregar programa/unidade à toa.
        if ($planoEntrega->isEmStatusParaEnvio()
            && $planoEntrega->programa
            && $planoEntrega->unidade
            && $planoEntrega->programa->unidade
        ) {
            return new ExportarPlanoEntregaJob(
                $tenantId,
                $planoEntrega->id,
                $origem,
                $planoEntrega->numero
            );
        }

        $planoEntregaRepository = app()->make(PlanoEntregaRepository::class);
        $planoEntregaRepository->registrarLog($planoEntrega, 'PE não está em status válido para envio ao PGD: ' . $planoEntrega->status);

        throw new EnvioNaoAgendadoException(
            tenant('id'),
            'PlanoEntrega',
            $planoEntrega->id,
            "PE não está em status válido para envio ao PGD: " . $planoEntrega->status,
            $planoEntrega->numero
        );
    }
}
