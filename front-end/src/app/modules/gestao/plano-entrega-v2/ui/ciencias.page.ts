import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { finalize } from 'rxjs';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { PlanoEntregaApiClient, PlanoEntregaCienciaPendente } from '../infra/plano-entrega-api.client';

interface AlteracaoResumo {
  campo: string;
  de: string;
  para: string;
}

/**
 * #2461 RN28-RN31: pendências de ciência de alterações em Planos de Entregas Em Execução.
 * A ciência é apenas informativa — a chefia da unidade imediatamente superior registra
 * que tomou conhecimento da alteração (não há reversão).
 */
@Component({
  selector: 'app-plano-entrega-v2-ciencias-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule, BreadcrumbComponent],
  templateUrl: './ciencias.page.html',
})
export class PlanoEntregaV2CienciasPage implements OnInit {
  private static readonly ROTULOS: Record<string, string> = {
    nome: 'Nome',
    data_inicio: 'Data de Início',
    data_fim: 'Data de Fim',
    unidade_id: 'Unidade',
    programa_id: 'Regramento',
    planejamento_id: 'Planejamento Institucional',
    cadeia_valor_id: 'Cadeia de Valor',
  };

  private readonly api = inject(PlanoEntregaApiClient);

  readonly loading = signal(false);
  readonly processando = signal(false);
  readonly erro = signal<string | null>(null);
  readonly itens = signal<PlanoEntregaCienciaPendente[]>([]);

  /** Confirmação de ciência para um item. */
  readonly confirmacao = signal<PlanoEntregaCienciaPendente | null>(null);

  readonly vazio = computed(() => !this.loading() && this.itens().length === 0);

  ngOnInit(): void {
    this.carregar();
  }

  carregar(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.api.listarCienciasPendentes()
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: itens => this.itens.set(itens),
        error: () => this.erro.set('Não foi possível carregar as pendências de ciência.'),
      });
  }

  /** Monta o resumo campo: anterior → novo a partir do audit. */
  alteracoes(item: PlanoEntregaCienciaPendente): AlteracaoResumo[] {
    const oldValues = item.audit?.old_values ?? {};
    const newValues = item.audit?.new_values ?? {};
    const campos = new Set<string>([...Object.keys(oldValues), ...Object.keys(newValues)]);

    const resumo: AlteracaoResumo[] = [];
    campos.forEach(campo => {
      const rotulo = PlanoEntregaV2CienciasPage.ROTULOS[campo];
      if (!rotulo) return; // ignora campos de controle (status, timestamps)
      const de = this.formatar(oldValues[campo]);
      const para = this.formatar(newValues[campo]);
      if (de !== para) {
        resumo.push({ campo: rotulo, de, para });
      }
    });
    return resumo;
  }

  abrirConfirmacao(item: PlanoEntregaCienciaPendente): void {
    if (this.processando()) return;
    this.confirmacao.set(item);
  }

  cancelarConfirmacao(): void {
    this.confirmacao.set(null);
  }

  confirmarCiencia(): void {
    const item = this.confirmacao();
    if (!item || this.processando()) return;

    this.processando.set(true);
    this.confirmacao.set(null);
    this.api.confirmarCiencia(item.id)
      .pipe(finalize(() => this.processando.set(false)))
      .subscribe({
        next: () => this.itens.update(lista => lista.filter(i => i.id !== item.id)),
        error: () => this.erro.set('Não foi possível registrar a ciência. Tente novamente.'),
      });
  }

  private formatar(valor: unknown): string {
    if (valor === null || valor === undefined || valor === '') return '—';
    const texto = String(valor);
    // Normaliza datas 'YYYY-MM-DD...' para 'DD/MM/YYYY'.
    const data = texto.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (data) {
      return `${data[3]}/${data[2]}/${data[1]}`;
    }
    return texto;
  }
}
