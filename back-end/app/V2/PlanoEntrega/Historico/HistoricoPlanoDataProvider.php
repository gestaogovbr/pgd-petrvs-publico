<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Historico;

use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaCiencia;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaCienciaRepository;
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
    /** #2461 RN68: campos do PE cuja edição caracteriza "Editar Informações Gerais". */
    private const CAMPOS_INFORMACOES_GERAIS = ['nome', 'data_inicio', 'data_fim', 'unidade_id', 'programa_id'];

    /**
     * #2461 RN68: campos da Entrega apresentados no diff de "Editar Dados da Entrega".
     * Curados para os dados de negócio da Modal Dados da Entrega — evita ruído de
     * colunas de controle (status/situacao/timestamps) na coluna Especificação.
     */
    private const CAMPOS_DADOS_ENTREGA = [
        'descricao_entrega', 'descricao', 'data_inicio', 'data_fim',
        'meta', 'descricao_meta', 'destinatario',
        'repeticao_ativa', 'repeticao_valor', 'repeticao_unidade',
        'iniciar_automaticamente',
    ];

    /** Campos tratados como booleanos (Sim/Não) na coluna Especificação. */
    private const CAMPOS_BOOLEANOS = ['iniciar_automaticamente', 'repeticao_ativa'];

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
        'repeticao_ativa' => 'Repetição da Meta',
        'repeticao_valor' => 'Intervalo de Repetição',
        'repeticao_unidade' => 'Unidade de Repetição',
        'iniciar_automaticamente' => 'Iniciar Automaticamente',
    ];

    public function __construct(
        private readonly PlanoEntregaCienciaRepository $cienciaRepository,
    ) {}

    /**
     * @return array<int, array{acao: string, data_hora: ?string, responsavel: ?string, especificacao: string, ciencia?: ?string}>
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

        // #2461 RN31: ciências indexadas por audit_id da edição que as originou.
        $cienciasPorAudit = $this->cienciaRepository->indexadasPorAudit($plano->id);

        $linhas = [];
        foreach ($audits as $audit) {
            $linha = $this->mapear($audit, $cienciasPorAudit[$audit->id] ?? null);
            if ($linha !== null) {
                $linhas[] = $linha;
            }
        }

        return $linhas;
    }

    /**
     * #2461 RN31: texto da ciência exibido na coluna Ação (subtexto da edição).
     * "Ciência pendente" enquanto não registrada; senão "Ciência dada por <nome> em <data/hora>".
     */
    private function textoCiencia(PlanoEntregaCiencia $ciencia): string
    {
        if ($ciencia->data_ciencia === null) {
            return 'Ciência pendente';
        }

        $nome = $ciencia->usuarioCiente?->nome ?? 'chefia do nível hierárquico superior';
        $quando = Carbon::parse($ciencia->data_ciencia)->format('d/m/Y H:i');

        return "Ciência dada por {$nome} em {$quando}";
    }

    /**
     * @return array{acao: string, data_hora: ?string, responsavel: ?string, especificacao: string, ciencia?: ?string}|null
     */
    private function mapear(Audit $audit, ?PlanoEntregaCiencia $ciencia = null): ?array
    {
        $acao = $this->resolverAcao($audit);
        if ($acao === null) {
            return null;
        }

        return [
            'acao' => $this->rotularAcao($audit, $acao),
            'data_hora' => $this->formatarDataHora($audit),
            'responsavel' => $audit->user?->nome,
            'especificacao' => $this->resolverEspecificacao($audit, $acao),
            'ciencia' => $ciencia !== null ? $this->textoCiencia($ciencia) : null,
        ];
    }

    /**
     * Para ações referentes a uma Entrega (edição de dados ou transição de ciclo
     * de vida), identifica QUAL entrega anexando seu identificador (UUID) —
     * estável e de tamanho fixo.
     */
    private function rotularAcao(Audit $audit, string $acao): string
    {
        if ($audit->auditable_type !== PlanoEntregaEntrega::class) {
            return $acao;
        }

        return sprintf('%s (%s)', $acao, (string) $audit->auditable_id);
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

        // Entrega: transições de ciclo de vida ganham rótulo específico
        // (Entrega iniciada/pausada/continuada/finalizada/finalização cancelada);
        // caso contrário, edição dos dados de negócio (RN67-III).
        if ($audit->event === 'updated') {
            $antigos = (array) ($audit->old_values ?? []);
            $transicao = $this->rotularTransicaoEntrega($antigos, $novos);
            if ($transicao !== null) {
                return $transicao;
            }

            if ($this->temCampoDe($novos, self::CAMPOS_DADOS_ENTREGA)) {
                return 'Editar Dados da Entrega';
            }
        }

        return null;
    }

    /**
     * #2499: mapeia a mudança de situação da Entrega para uma ação específica no
     * histórico. Usa a situação anterior para desambiguar as transições para
     * EM_ANDAMENTO (iniciada vs. continuada vs. finalização cancelada).
     *
     * @param array<string, mixed> $antigos
     * @param array<string, mixed> $novos
     */
    private function rotularTransicaoEntrega(array $antigos, array $novos): ?string
    {
        if (!array_key_exists('situacao', $novos)) {
            return null;
        }

        $de = $antigos['situacao'] ?? null;
        $para = $novos['situacao'];

        return match ($para) {
            'PAUSADA' => 'Entrega pausada',
            'FINALIZADA' => 'Entrega finalizada',
            'EM_ANDAMENTO' => match ($de) {
                'PAUSADA' => 'Entrega continuada',
                'FINALIZADA' => 'Finalização da Entrega cancelada',
                default => 'Entrega iniciada',
            },
            default => null,
        };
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
            : self::CAMPOS_DADOS_ENTREGA;

        $partes = [];
        foreach ($campos as $campo) {
            if (!array_key_exists($campo, $novos)) {
                continue;
            }
            $de = $this->formatarCampo($campo, $antigos[$campo] ?? null);
            $para = $this->formatarCampo($campo, $novos[$campo] ?? null);
            if ($de === $para) {
                continue;
            }
            $partes[] = sprintf('%s: %s → %s', $this->rotulo($campo), $de, $para);
        }

        return $partes === [] ? 'Não se aplica' : implode("\n", $partes);
    }

    /**
     * Formata o valor de um campo específico para exibição no diff (RN68),
     * tratando casos especiais (meta como quantitativo, campos booleanos).
     */
    private function formatarCampo(string $campo, mixed $valor): string
    {
        if ($campo === 'meta') {
            return $this->formatarMeta($valor);
        }

        if (in_array($campo, self::CAMPOS_BOOLEANOS, true)) {
            return $this->formatarBooleano($valor);
        }

        return $this->formatarValor($valor);
    }

    private function formatarMeta(mixed $valor): string
    {
        $meta = is_string($valor) ? json_decode($valor, true) : $valor;

        if (is_array($meta) && array_key_exists('quantitativo', $meta)) {
            return $this->formatarValor($meta['quantitativo']);
        }

        return $this->formatarValor($valor);
    }

    private function formatarBooleano(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '(vazio)';
        }

        return filter_var($valor, FILTER_VALIDATE_BOOLEAN) ? 'Sim' : 'Não';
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
