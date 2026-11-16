import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { NavigateService } from 'src/app/services/navigate.service';
import { AcompanhamentoEspecialFacade } from '../application/list.facade';
import { AcompanhamentoGrupoListaComponent } from './components/grupo-lista.component';
import { AcompanhamentoTreePickerComponent } from './components/tree-picker.component';
import {
  ACOMPANHAMENTO_CONFIRMAR_REMOCAO,
  ACOMPANHAMENTO_MENSAGEM_INFORMATIVA,
  ACOMPANHAMENTO_MENSAGEM_SEM_DADOS,
  ACOMPANHAMENTO_TOOLTIP_CATEGORIA,
  AcompanhamentoEntregaRow,
  AcompanhamentoSortColumn,
  AgrupamentoEspecial,
} from '../domain/types';
import { AcompanhamentoEspecialApiClient } from '../infra/acompanhamento-especial-api.client';

@Component({
  selector: 'app-acompanhamento-especial-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    CommonModule,
    FormsModule,
    WebcomponentsAngularModule,
    BreadcrumbComponent,
    AcompanhamentoGrupoListaComponent,
    AcompanhamentoTreePickerComponent,
  ],
  templateUrl: './list.page.html',
  styleUrls: ['./list.page.scss'],
})
export class AcompanhamentoEspecialPage implements OnInit {
  readonly facade = inject(AcompanhamentoEspecialFacade);
  readonly go = inject(NavigateService);
  private readonly api = inject(AcompanhamentoEspecialApiClient);

  readonly mensagem = ACOMPANHAMENTO_MENSAGEM_INFORMATIVA;
  readonly semDados = ACOMPANHAMENTO_MENSAGEM_SEM_DADOS;
  readonly tooltipCategoria = ACOMPANHAMENTO_TOOLTIP_CATEGORIA;
  readonly confirmacaoRemocao = ACOMPANHAMENTO_CONFIRMAR_REMOCAO;
  readonly modalDesmarcarAberto = signal(false);
  private pendenteDesmarcar: AcompanhamentoEntregaRow | null = null;

  ngOnInit(): void {
    this.facade.load();
  }

  onAgrupamento(valor: string): void {
    this.facade.setAgrupamento(valor as AgrupamentoEspecial);
  }

  onUnidade(valor: string): void {
    this.facade.setUnidade(valor || null);
  }

  onCategoriaFiltro(valor: string): void {
    this.facade.setCategoriaFiltro(valor || null);
  }

  onConsultar(): void {
    this.facade.load();
  }

  limparFiltros(): void {
    this.facade.limparFiltros();
  }

  onSort(column: AcompanhamentoSortColumn): void {
    this.facade.toggleSort(column);
  }

  onColumnFilter(column: AcompanhamentoSortColumn, value: string): void {
    this.facade.setColumnFilter(column, value);
  }

  abrirEntrega(row: AcompanhamentoEntregaRow): void {
    this.go.navigate(
      { route: ['gestao', 'plano-entrega', 'entrega', row.id, 'consult'] },
      { modal: true },
    );
  }

  abrirPlano(row: AcompanhamentoEntregaRow): void {
    this.go.navigate(
      { route: ['gestao', 'plano-entrega', row.plano_id, 'consult'] },
      { modal: true },
    );
  }

  desmarcar(row: AcompanhamentoEntregaRow): void {
    this.pendenteDesmarcar = row;
    this.modalDesmarcarAberto.set(true);
  }

  confirmarDesmarcar(): void {
    const row = this.pendenteDesmarcar;
    this.fecharModalDesmarcar();
    if (!row) return;
    this.api.desmarcar(row.id).subscribe({
      next: () => this.facade.load(),
    });
  }

  fecharModalDesmarcar(): void {
    this.modalDesmarcarAberto.set(false);
    this.pendenteDesmarcar = null;
  }

  recarregar(): void {
    this.facade.load();
  }
}
