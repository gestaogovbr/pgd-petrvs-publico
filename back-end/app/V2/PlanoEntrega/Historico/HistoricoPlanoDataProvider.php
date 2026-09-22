<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Historico;

use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use Illuminate\Support\Carbon;

/**
 * #2461 RN66-69: "log-lite" do bloco Histórico da Tela Específica do Plano de Entregas.
 *
 * Fonte: a auditoria (tabela audits, pacote owen-it) do próprio PE e de suas Entregas.
 * Diferente do Log completo (#Log, gated por MOD_AUDIT_LOG, paginado/filtrável), este
 * provider é enxuto e curado: mapeia os eventos de auditoria SOMENTE para as ações da
 * RN67 (Incluir, Editar Informações Gerais, Editar Dados da Entrega, Homologação,
 * Avaliação) e monta a coluna Especificação como o diff campo: anterior → atual (RN68),
 * ou "Não se aplica" quando não houver diff aplicável (RN69).
 */
class HistoricoPlanoDataProvider
{
    /** Campos do PE cuja edição caracteriza "Editar Informações Gerais" (RN67-II). */
    private const CAMPOS_INFORMACOES_GERAIS = ['nome', 'data_inicio', 'data_fim', 'unidade_id', 'programa_id'];

    /** Rótulos amigáveis dos campos para a coluna Especificação (RN68). */
    private const ROTULOS_CAMPOS = [
        'nome' => 'Nome',
        'data_inicio' => 'Data de Início',
        'data_fim' => 'Data de Fim',
        'unidade_id' => 'Unidade',
        'programa_id' => 'Regramento',
        'descricao_entrega' => 'Nome da Entrega',
        'descricao' => 'Descrição',
        'descricao_meta' => 'Descrição da Meta',
        'meta' => 'Meta',
        'destinatario' => 'Destinatário',
        'ponto_focal_id' => 'Ponto Focal',
        'data' => 'Data',
    ];

    /**
     * @return array<int, array{acao: string, data_hora: ?string, responsavel: ?string, especificacao: string}>
     */
    public function historico(PlanoEntrega $plano): array
    {
        $entregaIds = PlanoEntregaEntrega::where('plano_entrega_id', $plano->id)
            ->pluck('id')
            ->all();

        $audits = Audit::query()
            ->with('user:id,nome')
            ->where(function ($q) use ($plano, $entregaIds) {
                $q->where(function ($pe) use ($plano) {
                    $pe->where('auditable_type', PlanoEntrega::class)
                        ->where('auditable_id', $plano->id);
                });
                if (!empty($entregaIds)) {
                    $q->orWhere(function ($ent) use ($entregaIds) {
                        $ent->where('auditable_type', PlanoEntregaEntrega::class)
                            ->whereIn('auditable_id', $entregaIds);
                    });
                }
            })
            ->orderBy('created_at')
            ->get();

        $linhas = [];
        foreach ($audits as $audit) {
            $linha = $this->mapear($audit);
            if ($linha !== null) {
                $linhas[] = $linha;
            }
        }

        return $linhas;
    }

    /**
     * @return array{acao: string, data_hora: ?string, responsavel: ?string, especificacao: string}|null
     */
    private function mapear(Audit $audit): ?array
    {
        $acao = $this->resolverAcao($audit);
        if ($acao === null) {
            return null;
        }

        return [
            'acao' => $acao,
            'data_hora' => $this->formatarDataHora($audit),
            'responsavel' => $audit->user?->nome,
            'especificacao' => $this->resolverEspecificacao($audit, $acao),
        ];
    }

    private function formatarDataHora(Audit $audit): ?string
    {
        // O model Audit expõe created_at já formatado (d/m/Y - H:i:s) via accessor;
        // usamos o valor cru do banco para normalizar de forma confiável.
        $raw = $audit->getRawOriginal('created_at') ?? $audit->getAttribute('created_at');

        if ($raw === null || $raw === '') {
            return null;
        }

        if ($raw instanceof \DateTimeInterface) {
            return Carbon::instance($raw)->toDateTimeString();
        }

        $texto = (string) $raw;

        // Já formatado como d/m/Y[ - H:i:s]: preserva.
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}/', $texto)) {
            return $texto;
        }

        return Carbon::parse($texto)->toDateTimeString();
    }

    private function resolverAcao(Audit $audit): ?string
    {
        $isPlano = $audit->auditable_type === PlanoEntrega::class;
        $novos = (array) ($audit->new_values ?? []);

        if ($isPlano) {
            if ($audit->event === 'created') {
                return 'Incluir';
            }

            if ($audit->event === 'updated') {
                // Homologação/Avaliação são inferidas pela transição de status.
                if (array_key_exists('status', $novos)) {
                    return match ($novos['status']) {
                        'AVALIADO' => 'Avaliação',
                        'ATIVO' => 'Homologação',
                        default => null, // demais transições (HOMOLOGANDO, CONCLUIDO, cancelamentos) fora da RN67
                    };
                }

                // Edição de campos das Informações Gerais.
                if ($this->temCampoDe($novos, self::CAMPOS_INFORMACOES_GERAIS)) {
                    return 'Editar Informações Gerais';
                }

                return null;
            }

            return null;
        }

        // Entrega: inclusão/edição dos dados da Entrega.
        if ($audit->event === 'created' || $audit->event === 'updated') {
            return 'Editar Dados da Entrega';
        }

        return null;
    }

    private function resolverEspecificacao(Audit $audit, string $acao): string
    {
        // Apenas as ações de edição apresentam diff (RN68); as demais: "Não se aplica" (RN69).
        if ($acao !== 'Editar Informações Gerais' && $acao !== 'Editar Dados da Entrega') {
            return 'Não se aplica';
        }

        $antigos = (array) ($audit->old_values ?? []);
        $novos = (array) ($audit->new_values ?? []);

        $campos = $acao === 'Editar Informações Gerais'
            ? self::CAMPOS_INFORMACOES_GERAIS
            : array_keys($novos);

        $partes = [];
        foreach ($campos as $campo) {
            if (!array_key_exists($campo, $novos)) {
                continue;
            }
            $de = $this->formatarValor($antigos[$campo] ?? null);
            $para = $this->formatarValor($novos[$campo] ?? null);
            if ($de === $para) {
                continue;
            }
            $partes[] = sprintf('%s: %s → %s', $this->rotulo($campo), $de, $para);
        }

        return $partes === [] ? 'Não se aplica' : implode('; ', $partes);
    }

    /**
     * @param array<string, mixed> $valores
     * @param array<int, string> $campos
     */
    private function temCampoDe(array $valores, array $campos): bool
    {
        foreach ($campos as $campo) {
            if (array_key_exists($campo, $valores)) {
                return true;
            }
        }

        return false;
    }

    private function rotulo(string $campo): string
    {
        return self::ROTULOS_CAMPOS[$campo] ?? $campo;
    }

    private function formatarValor(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '(vazio)';
        }

        if (is_bool($valor)) {
            return $valor ? 'Sim' : 'Não';
        }

        if (is_array($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE) ?: '(vazio)';
        }

        $texto = (string) $valor;

        // Normaliza datetime para data (as datas do PE/Entrega são de dia inteiro).
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T]\d{2}:\d{2}/', $texto, $m)) {
            return Carbon::parse($m[1])->format('d/m/Y');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
            return Carbon::parse($texto)->format('d/m/Y');
        }

        return $texto;
    }
}
