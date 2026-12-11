<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Historico;

use App\Enums\EntregaSituacao;
use App\Enums\PlanoEntregaStatus;
use App\Models\Audit;
use App\Models\Avaliacao;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaCiencia;
use App\Models\PlanoEntregaEntrega;
use Illuminate\Support\Carbon;

/**
 * #2461 RN66-69: formatação/interpretação do bloco Histórico do Plano de Entregas.
 *
 * Recebe dados já obtidos da fonte (auditoria e ciências) e os transforma para exibição:
 * classifica a ação (RN67), rotula, monta a coluna Especificação como diff
 * "campo: anterior → atual" (RN68) e formata valores (datas, booleanos, meta). Não
 * acessa repositório/fonte de dados — apenas transforma o que recebe em memória.
 *
     * @deprecated Bloco Histórico removido da Tela Específica do PE v2 (endpoint removido
     *             em routes/api_tenant/v2/plano-entrega.php). Sem consumidor no front-end;
     *             mantido temporariamente para eventual reuso.
 */
class HistoricoPlanoFormatter
{
    /** #2461 RN68: campos do PE cuja edição caracteriza "Editar Informações Gerais". */
    private const CAMPOS_INFORMACOES_GERAIS = ['nome', 'data_inicio', 'data_fim', 'unidade_id', 'programa_id'];

    /**
     * #2461 RN68: campos da Entrega que caracterizam "Editar Dados da Entrega".
     * Curados para os dados de negócio da Modal Dados da Entrega — evita ruído de
     * colunas de controle (status/situacao/timestamps).
     */
    private const CAMPOS_DADOS_ENTREGA = [
        'descricao_entrega', 'descricao', 'data_inicio', 'data_fim',
        'meta', 'progresso_inicio', 'descricao_meta', 'destinatario',
        'repeticao_ativa', 'repeticao_valor', 'repeticao_unidade',
        'iniciar_automaticamente',
    ];

    private const ACAO_EDITAR_INFORMACOES_GERAIS = 'Editar Informações Gerais';
    private const ACAO_EDITAR_DADOS_ENTREGA = 'Editar Dados da Entrega';
    private const ACAO_INCLUIR_ENTREGA = 'Incluir Entrega';
    private const ACAO_AVALIACAO = 'Avaliação';
    private const ACAO_CANCELAMENTO_AVALIACAO = 'Cancelamento da Avaliação';
    private const NAO_SE_APLICA = 'Não se aplica';
    private const FORMATO_DATA_HORA = 'd/m/Y H:i';
    private const MAX_DECODIFICACOES_NOTA = 2;

    /** Campos tratados como booleanos (Sim/Não) na coluna Especificação. */
    private const CAMPOS_BOOLEANOS = ['iniciar_automaticamente', 'repeticao_ativa'];

    /** Rótulos amigáveis dos campos para a coluna Especificação (RN68). */
    private const ROTULOS_CAMPOS = [
        'nome' => 'Nome',
        'data_inicio' => 'Data de Início',
        'data_fim' => 'Data de Fim',
        'unidade_id' => 'Unidade',
        'programa_id' => 'Regramento',
        'descricao' => 'Nome da Entrega',
        'descricao_entrega' => 'Descrição da Entrega',
        'descricao_meta' => 'Descrição da Meta',
        'meta' => 'Meta',
        'progresso_inicio' => 'Progresso ao início deste plano',
        'destinatario' => 'Destinatário',
        'ponto_focal_id' => 'Ponto Focal',
        'data' => 'Data',
        'repeticao_ativa' => 'Repetição da Meta',
        'repeticao_valor' => 'Intervalo de Repetição',
        'repeticao_unidade' => 'Unidade de Repetição',
        'iniciar_automaticamente' => 'Iniciar Automaticamente',
    ];

    /**
     * Monta a linha do histórico a partir de um audit (e da ciência da edição, quando houver).
     * Retorna null quando o evento não corresponde a uma ação da RN67.
     *
     * @param array<string, Avaliacao> $avaliacoesPorId avaliações do PE (inclusive canceladas), por id
     * @return array{acao: string, data_hora: ?string, responsavel: ?string, especificacao: string, ciencia?: ?string}|null
     */
    public function linha(Audit $audit, ?PlanoEntregaCiencia $ciencia = null, array $avaliacoesPorId = []): ?array
    {
        $acao = $this->resolverAcao($audit);
        if ($acao === null) {
            return null;
        }

        return [
            'acao' => $this->rotularAcao($audit, $acao),
            'data_hora' => $this->dataHora($audit),
            'responsavel' => $audit->user?->nome_exibicao,
            'especificacao' => $this->especificacao($audit, $acao, $avaliacoesPorId),
            'ciencia' => $ciencia !== null ? $this->textoCiencia($ciencia) : null,
        ];
    }

    /**
     * #2461 RN67: classifica o evento de auditoria em uma ação do histórico
     * (ou null quando o evento não deve ser exibido).
     */
    private function resolverAcao(Audit $audit): ?string
    {
        if ($audit->auditable_type === PlanoEntrega::class) {
            return $this->resolverAcaoPlano($audit);
        }

        return $this->resolverAcaoEntrega($audit);
    }

    private function resolverAcaoPlano(Audit $audit): ?string
    {
        if ($audit->event === 'created') {
            return 'Incluir';
        }

        if ($audit->event !== 'updated') {
            return null;
        }

        $novos = (array) ($audit->new_values ?? []);

        // #2498 RN68: avaliação e cancelamento são inferidos pelo vínculo avaliacao_id do plano.
        if (array_key_exists('avaliacao_id', $novos)) {
            return empty($novos['avaliacao_id']) ? self::ACAO_CANCELAMENTO_AVALIACAO : self::ACAO_AVALIACAO;
        }

        // Homologação é inferida pela transição de status.
        if (array_key_exists('status', $novos)) {
            return match ($novos['status']) {
                PlanoEntregaStatus::ATIVO->value => 'Homologação',
                default => null, // demais transições ficam fora da RN67; AVALIADO é coberto por avaliacao_id
            };
        }

        // Edição de campos das Informações Gerais.
        if ($this->temCampoDe($novos, self::CAMPOS_INFORMACOES_GERAIS)) {
            return self::ACAO_EDITAR_INFORMACOES_GERAIS;
        }

        return null;
    }

    private function resolverAcaoEntrega(Audit $audit): ?string
    {
        if ($audit->event === 'created') {
            return self::ACAO_INCLUIR_ENTREGA;
        }

        if ($audit->event !== 'updated') {
            return null;
        }

        $antigos = (array) ($audit->old_values ?? []);
        $novos = (array) ($audit->new_values ?? []);

        // Transições de ciclo de vida ganham rótulo específico.
        $transicao = $this->rotularTransicaoEntrega($antigos, $novos);
        if ($transicao !== null) {
            return $transicao;
        }

        // Caso contrário, edição dos dados de negócio (RN67-III).
        if ($this->temCampoDe($novos, self::CAMPOS_DADOS_ENTREGA)) {
            return self::ACAO_EDITAR_DADOS_ENTREGA;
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
            EntregaSituacao::PAUSADA->value => 'Entrega pausada',
            EntregaSituacao::FINALIZADA->value => 'Entrega finalizada',
            EntregaSituacao::EM_ANDAMENTO->value => match ($de) {
                EntregaSituacao::PAUSADA->value => 'Entrega continuada',
                EntregaSituacao::FINALIZADA->value => 'Finalização da Entrega cancelada',
                default => 'Entrega iniciada',
            },
            default => null,
        };
    }

    /**
     * Para ações referentes a uma Entrega, identifica QUAL entrega anexando seu
     * identificador (UUID) — estável e de tamanho fixo.
     */
    private function rotularAcao(Audit $audit, string $acao): string
    {
        if ($audit->auditable_type !== PlanoEntregaEntrega::class) {
            return $acao;
        }

        return sprintf('%s (%s)', $acao, (string) $audit->auditable_id);
    }

    /**
     * #2461 RN68/RN69: coluna Especificação — diff dos campos da ação, ou "Não se aplica".
     *
     * @param array<string, Avaliacao> $avaliacoesPorId
     */
    private function especificacao(Audit $audit, string $acao, array $avaliacoesPorId): string
    {
        return match ($acao) {
            self::ACAO_EDITAR_INFORMACOES_GERAIS => $this->especificacaoDiff($audit, self::CAMPOS_INFORMACOES_GERAIS),
            self::ACAO_EDITAR_DADOS_ENTREGA => $this->especificacaoDiff($audit, self::CAMPOS_DADOS_ENTREGA),
            self::ACAO_INCLUIR_ENTREGA => $this->especificacaoDiff($audit, self::CAMPOS_DADOS_ENTREGA),
            self::ACAO_AVALIACAO => $this->especificacaoAvaliacao($audit, $avaliacoesPorId),
            self::ACAO_CANCELAMENTO_AVALIACAO => $this->especificacaoCancelamento($audit, $avaliacoesPorId),
            default => self::NAO_SE_APLICA,
        };
    }

    /**
     * @param array<string, Avaliacao> $avaliacoesPorId
     */
    private function especificacaoAvaliacao(Audit $audit, array $avaliacoesPorId): string
    {
        $avaliacao = $this->avaliacaoDoAudit((array) ($audit->new_values ?? []), $avaliacoesPorId);
        if ($avaliacao === null) {
            return self::NAO_SE_APLICA;
        }

        return $this->linhasEspecificacao([
            'Nota' => $this->notaAvaliacao($avaliacao),
            'Justificativa' => $this->textoLivre($avaliacao->justificativa),
        ]);
    }

    /**
     * #2498 RN68.II-III: exibe os valores da avaliação cancelada e o motivo do cancelamento.
     *
     * @param array<string, Avaliacao> $avaliacoesPorId
     */
    private function especificacaoCancelamento(Audit $audit, array $avaliacoesPorId): string
    {
        // No cancelamento o vínculo vai para null: a avaliação cancelada é o valor anterior.
        $avaliacao = $this->avaliacaoDoAudit((array) ($audit->old_values ?? []), $avaliacoesPorId);
        if ($avaliacao === null) {
            return self::NAO_SE_APLICA;
        }

        return $this->linhasEspecificacao([
            'Nota cancelada' => $this->notaAvaliacao($avaliacao),
            'Avaliador' => $avaliacao->avaliador?->nome_exibicao,
            'Data da avaliação' => $this->formatarDataHora($avaliacao->data_avaliacao),
            'Justificativa da avaliação' => $this->textoLivre($avaliacao->justificativa),
            'Motivo do cancelamento' => $this->textoLivre($avaliacao->justificativa_cancelamento),
        ]);
    }

    /**
     * @param array<string, mixed> $valores old_values ou new_values do audit
     * @param array<string, Avaliacao> $avaliacoesPorId
     */
    private function avaliacaoDoAudit(array $valores, array $avaliacoesPorId): ?Avaliacao
    {
        $id = $valores['avaliacao_id'] ?? null;
        if (empty($id)) {
            return null;
        }

        return $avaliacoesPorId[(string) $id] ?? null;
    }

    /**
     * Monta as linhas "Rótulo: valor" omitindo valores vazios.
     *
     * @param array<string, ?string> $campos
     */
    private function linhasEspecificacao(array $campos): string
    {
        $partes = [];
        foreach ($campos as $rotulo => $valor) {
            if ($valor === null || $valor === '') {
                continue;
            }
            $partes[] = sprintf('%s: %s', $rotulo, $valor);
        }

        return $partes === [] ? self::NAO_SE_APLICA : implode("\n", $partes);
    }

    /**
     * A coluna nota é JSON e, conforme o fluxo de gravação, pode estar codificada
     * duas vezes (ex.: "\"Adequado\""); decodifica até obter o texto simples.
     */
    private function notaAvaliacao(Avaliacao $avaliacao): ?string
    {
        $nota = $avaliacao->getRawOriginal('nota');
        if ($nota === null) {
            return null;
        }

        for ($i = 0; $i < self::MAX_DECODIFICACOES_NOTA && is_string($nota); $i++) {
            $decodificada = json_decode($nota, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                break;
            }
            $nota = $decodificada;
        }

        return is_scalar($nota) ? (string) $nota : $this->formatarValor($nota);
    }

    /** Texto livre em uma única linha, pois a Especificação usa quebra de linha como separador. */
    private function textoLivre(?string $texto): ?string
    {
        if ($texto === null) {
            return null;
        }

        return trim((string) preg_replace('/\s*\R\s*/', ' ', $texto));
    }

    private function formatarDataHora(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return Carbon::parse($valor)->format(self::FORMATO_DATA_HORA);
    }

    /**
     * #2461 RN68: monta o diff "rótulo: anterior → atual" dos campos informados.
     *
     * @param array<int, string> $campos
     */
    private function especificacaoDiff(Audit $audit, array $campos): string
    {
        $antigos = (array) ($audit->old_values ?? []);
        $novos = (array) ($audit->new_values ?? []);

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

        return $partes === [] ? self::NAO_SE_APLICA : implode("\n", $partes);
    }

    /**
     * #2461 RN31: texto da ciência exibido no histórico (subtexto da edição).
     * "Ciência pendente" enquanto não registrada; senão "Ciência dada por <nome> em <data/hora>".
     */
    private function textoCiencia(PlanoEntregaCiencia $ciencia): string
    {
        if ($ciencia->confirmado_at === null) {
            return 'Ciência pendente';
        }

        $nome = $ciencia->usuarioCiente?->nome_exibicao ?? 'chefia do nível hierárquico superior';
        $quando = Carbon::parse($ciencia->confirmado_at)->format('d/m/Y H:i');

        return "Ciência dada por {$nome} em {$quando}";
    }

    private function dataHora(Audit $audit): ?string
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

    private function rotulo(string $campo): string
    {
        return self::ROTULOS_CAMPOS[$campo] ?? $campo;
    }

    /**
     * Formata o valor de um campo específico para exibição no diff (RN68),
     * tratando casos especiais (meta como quantitativo, campos booleanos).
     */
    private function formatarCampo(string $campo, mixed $valor): string
    {
        if ($campo === 'meta' || $campo === 'progresso_inicio') {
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

        if (is_array($meta)) {
            if (array_key_exists('quantitativo', $meta)) {
                return $this->formatarValor($meta['quantitativo']);
            }
            if (array_key_exists('porcentagem', $meta)) {
                return $this->formatarValor($meta['porcentagem']) . '%';
            }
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
}
