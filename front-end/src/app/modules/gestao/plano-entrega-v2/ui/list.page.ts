import { ChangeDetectionStrategy, Component, OnInit, inject, signal, computed } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { PaginationV2Component } from 'src/app/v2/components/pagination/pagination.component';
import { AuthService } from 'src/app/services/auth.service';
import { PlanoEntregaApiClient, PlanoEntregaListItem, PlanoEntregaPage } from '../infra/plano-entrega-api.client';

@Component({
  selector: 'app-plano-entrega-v2-list-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, ReactiveFormsModule, WebcomponentsAngularModule, BreadcrumbComponent, PaginationV2Component],
  templateUrl: './list.page.html',
})
export class PlanoEntregaV2ListPage implements OnInit {
  private readonly api = inject(PlanoEntregaApiClient);
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);

  readonly loading = signal(false);
  readonly data = signal<PlanoEntregaPage | null>(null);
  readonly items = computed(() => this.data()?.data ?? []);
  readonly total = computed(() => this.data()?.total ?? 0);
  readonly lastPage = computed(() => this.data()?.last_page ?? 1);
  readonly page = signal(1);
  readonly advanced = signal(false);

  readonly filters: FormGroup<{
    data_inicio: FormControl<string | null>;
    data_fim: FormControl<string | null>;
    subordinadas: FormControl<boolean>;
    vigentes: FormControl<boolean>;
    arquivados: FormControl<boolean>;
    nome: FormControl<string>;
    numero: FormControl<string>;
    status: FormControl<string>;
  }> = this.fb.group({
    data_inicio: this.fb.control<string | null>(null),
    data_fim: this.fb.control<string | null>(null),
    subordinadas: this.fb.nonNullable.control(true),
    vigentes: this.fb.nonNullable.control(false),
    arquivados: this.fb.nonNullable.control(false),
    nome: this.fb.nonNullable.control(''),
    numero: this.fb.nonNullable.control(''),
    status: this.fb.nonNullable.control(''),
  });

  readonly statusOptions = [
    { value: '', label: 'Todos' },
    { value: 'INCLUIDO', label: 'Rascunho' },
    { value: 'HOMOLOGANDO', label: 'Aguardando Homologação' },
    { value: 'ATIVO', label: 'Em Execução' },
    { value: 'CONCLUIDO', label: 'Concluído' },
    { value: 'CANCELADO', label: 'Cancelado' },
  ];

  get isParticipante(): boolean {
    return this.auth.isUsuarioParticipante();
  }

  ngOnInit(): void {
    if (this.isParticipante) {
      this.filters.controls.subordinadas.setValue(false);
      this.filters.controls.subordinadas.disable({ emitEvent: false });
    }
    this.load();
  }

  toggleAdvanced(): void {
    this.advanced.set(!this.advanced());
  }

  onConsultar(): void {
    this.page.set(1);
    this.load();
  }

  onPageChange(page: number): void {
    this.page.set(page);
    this.load();
  }

  onToggleChange(field: 'vigentes' | 'arquivados' | 'subordinadas', value: boolean): void {
    this.filters.controls[field].setValue(value);

    if (field === 'vigentes' && value) {
      this.filters.controls.arquivados.setValue(false);
    }
    if (field === 'arquivados' && value) {
      this.filters.controls.vigentes.setValue(false);
    }

    this.page.set(1);
    this.load();
  }

  limparFiltros(): void {
    this.advanced.set(false);
    this.filters.reset({
      data_inicio: null,
      data_fim: null,
      subordinadas: !this.isParticipante,
      vigentes: false,
      arquivados: false,
      nome: '',
      numero: '',
      status: '',
    });
    this.page.set(1);
    this.load();
  }

  statusLabel(status: string): string {
    return this.statusOptions.find(o => o.value === status)?.label ?? status;
  }

  isPlanoDoDia(p: PlanoEntregaListItem): boolean {
    if (!p.data_inicio || !p.data_fim) return false;
    const hoje = new Date();
    hoje.setHours(0, 0, 0, 0);
    const inicio = new Date(p.data_inicio);
    inicio.setHours(0, 0, 0, 0);
    const fim = new Date(p.data_fim);
    fim.setHours(0, 0, 0, 0);
    return inicio <= hoje && fim >= hoje;
  }

  private load(): void {
    this.loading.set(true);
    const raw = this.filters.getRawValue();
    const filters: Record<string, unknown> = {};

    if (raw.data_inicio) filters['data_inicio'] = raw.data_inicio;
    if (raw.data_fim) filters['data_fim'] = raw.data_fim;
    if (raw.subordinadas) filters['subordinadas'] = true;
    if (raw.vigentes) filters['vigentes'] = true;
    if (raw.arquivados) filters['arquivados'] = true;
    if (raw.nome.trim()) filters['nome'] = raw.nome.trim();
    if (raw.numero.trim()) filters['numero'] = raw.numero.trim();
    if (raw.status) filters['status'] = raw.status;

    if (!raw.subordinadas) {
      filters['unidade_id'] = this.auth.unidade?.id;
    }

    this.api.listagem({ page: this.page(), size: 15, filters }).subscribe({
      next: (result) => {
        this.data.set(result);
        this.loading.set(false);
      },
      error: () => {
        this.data.set(null);
        this.loading.set(false);
      },
    });
  }
}
