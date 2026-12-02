<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial;

final class AcompanhamentoEspecialConstantes
{
    public const AGRUPAMENTO_UNIDADE = 'unidade';

    public const AGRUPAMENTO_CATEGORIA = 'categoria';

    public const GRUPO_SEM_CATEGORIA_ID = 'sem-categoria';

    public const GRUPO_SEM_CATEGORIA_NOME = 'Sem categoria';

    public const NOME_CATEGORIA_MAX_LENGTH = 100;

    public const MENSAGEM_CATEGORIA_DUPLICADA = 'Já existe uma categoria com esse nome.';

    public const MENSAGEM_SEM_DADOS = 'Sem dados para exibir.';

    public const CAPACIDADE_QUALQUER_UNIDADE = 'MOD_PENT_QQR_UND';

    /** @var list<string> */
    public const COLUNAS_FILTRO_GRID = [
        'entregaNome',
        'demandanteHierarquia',
        'destinatario',
        'data_inicio',
        'data_fim',
        'meta_planejado',
        'meta_alcancado',
        'situacao',
        'plano_rotulo',
        'categoria_nome',
    ];

    /** @var list<string> */
    public const PALETA_CORES = [
        '#2563EB',
        '#DC2626',
        '#16A34A',
        '#D97706',
        '#7C3AED',
        '#DB2777',
        '#0891B2',
        '#65A30D',
        '#EA580C',
        '#4F46E5',
        '#0F766E',
        '#BE185D',
    ];
}
