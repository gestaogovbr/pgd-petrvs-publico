import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { EntregaDetalhe } from '../../infra/plano-entrega-api.client';
import { tipoMetaLabel } from '../tipo-meta.label';
import { MetaValorPipe } from '../meta-valor.pipe';

/**
 * #2681: Cabeçalho padrão da Entrega nos modais (Execução, Vínculos e
 * Registros Individuais). Exibe Nº, Nome da Entrega, Meta, Tipo de meta e
 * Execução prevista em uma `br-list` horizontal do gov.br — que também
 * empilha os itens em telas pequenas, sem CSS custom.
 */
@Component({
  selector: 'app-entrega-cabecalho',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [WebcomponentsAngularModule, MetaValorPipe],
  templateUrl: './entrega-cabecalho.component.html',
  styleUrl: './entrega-cabecalho.component.scss',
})
export class EntregaCabecalhoComponent {
  readonly entrega = input.required<Pick<EntregaDetalhe, 'numero' | 'nome' | 'meta_valor' | 'tipo_meta' | 'data_inicio' | 'data_fim'>>();

  readonly tipoMeta = computed(() => tipoMetaLabel(this.entrega().tipo_meta));

  /** Período dd/MM/yyyy a dd/MM/yyyy; '-' quando a data é nula ou inválida. */
  readonly periodo = computed(() => {
    const { data_inicio, data_fim } = this.entrega();

    /**
     * Interpreta a data no fuso local, aceitando os formatos do backend
     * ('YYYY-MM-DD' e 'YYYY-MM-DD HH:mm:ss'). O parse quebra a hora e força
     * meia-noite local: sem isso, a data ISO ('YYYY-MM-DD') é lida como UTC
     * e cai no dia anterior em fusos negativos (ex.: America/Sao_Paulo).
     */
    const parse = (valor: string | null): Date | null => {
      if (!valor) return null;
      const data = new Date(`${valor.split(/[ T]/)[0]}T00:00:00`);
      return Number.isNaN(data.getTime()) ? null : data;
    };
    const formato: Intl.DateTimeFormatOptions = { day: '2-digit', month: '2-digit', year: 'numeric' };
    const fmt = (d: Date | null) => (d ? d.toLocaleDateString('pt-BR', formato) : '-');
    return `${fmt(parse(data_inicio))} a ${fmt(parse(data_fim))}`;
  });
}
