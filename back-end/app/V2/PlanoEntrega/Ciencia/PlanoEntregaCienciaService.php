<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Ciencia;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntregaCiencia;
use App\Repository\PlanoEntregaCienciaRepository;
use App\Repository\UnidadeRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * #2461 RN29-RN31: registro da Ciência de alterações em Plano de Entregas Em Execução.
 *
 * A ciência é apenas informativa: a chefia titular/substituta da unidade imediatamente
 * superior à executora sinaliza que tomou conhecimento da alteração. A ciência é
 * posterior e NÃO surte efeito sobre a alteração já aplicada (não há reversão).
 */
class PlanoEntregaCienciaService
{
    public function __construct(
        private readonly PlanoEntregaCienciaRepository $cienciaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    /**
     * RN30: a chefia da unidade superior registra a ciência da alteração.
     */
    public function confirmar(string $cienciaId): PlanoEntregaCiencia
    {
        $ciencia = $this->carregarPendenteAutorizada($cienciaId);

        return DB::transaction(function () use ($ciencia) {
            return $this->cienciaRepository->update($ciencia->id, [
                'usuario_ciente_id' => (string) Auth::id(),
                'confirmado_at' => now(),
            ]) ?? $ciencia;
        });
    }

    private function carregarPendenteAutorizada(string $cienciaId): PlanoEntregaCiencia
    {
        $ciencia = $this->cienciaRepository->findPendenteComRelacoes($cienciaId);

        if ($ciencia === null) {
            throw new NotFoundException('Pendência de ciência não encontrada ou já resolvida.');
        }

        // RN29/RN91: somente a chefia titular/substituta da unidade imediatamente superior.
        if (!$this->unidadeRepository->isUsuarioChefiaDaUnidade($ciencia->unidade_id, (string) Auth::id())) {
            throw new ForbiddenException('Somente a chefia da unidade imediatamente superior pode dar ciência desta alteração.');
        }

        return $ciencia;
    }
}
