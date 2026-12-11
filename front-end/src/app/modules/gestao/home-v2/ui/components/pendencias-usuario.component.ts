import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router } from '@angular/router';
import { HomeApiClient, PendenciasUsuario } from '../../infra/home-api.client';
import { HOME_ERRO_RECUPERAR_DADOS } from '../../home.constants';
import { AuthService } from 'src/app/services/auth.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { chaveFiltrosPlanoTrabalho } from 'src/app/modules/gestao/plano-trabalho-v2/application/plano-trabalho-filtros-sessao.service';

@Component({
  selector: 'home-pendencias-usuario',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule],
  styleUrls: ['../home.styles.scss'],
  templateUrl: './pendencias-usuario.component.html',
})
export class PendenciasUsuarioComponent implements OnInit {
  private readonly homeApi = inject(HomeApiClient);
  private readonly router = inject(Router);
  private readonly auth = inject(AuthService);
  private readonly filterStorage = inject(FilterStorageService);

  readonly data = signal<PendenciasUsuario | null>(null);
  readonly loading = signal(false);
  readonly erro = signal<string | null>(null);

  readonly totalPendenciasPE = computed(() => {
    const d = this.data();
    if (!d) return 0;
    return d.assinaturas_pe_pendentes + d.registros_execucao_pe_atraso + d.avaliacoes_pe_pendentes + d.ciencias_pe_pendentes;
  });

  readonly totalPendenciasPT = computed(() => {
    const d = this.data();
    if (!d) return 0;
    return d.assinaturas_pt_pendentes + d.registros_execucao_pt_atraso + d.avaliacoes_pt_pendentes;
  });

  ngOnInit(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.homeApi.getPendenciasGlobal().subscribe({
      next: (r) => { this.data.set(r); this.loading.set(false); },
      error: () => { this.data.set(null); this.erro.set(HOME_ERRO_RECUPERAR_DADOS); this.loading.set(false); },
    });
  }

  irParaAssinaturasPE(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2'], { queryParams: { origem: 'homologacao-pendente' } });
  }

  irParaAssinaturasPT(): void {
    this.salvarFiltrosPT({ minhas_pendencias: true, aguardando_minha_assinatura: true, meus_planos: false });
    this.router.navigate(['gestao', 'plano-trabalho-v2']);
  }

  irParaRegistrosExecucaoPE(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2'], { queryParams: { origem: 'registro-execucao-atraso' } });
  }

  irParaRegistrosExecucaoPT(): void {
    this.salvarFiltrosPT({ minhas_pendencias: true, registro_execucao_atraso: true, meus_planos: true });
    this.router.navigate(['gestao', 'plano-trabalho-v2']);
  }

  irParaAvaliacoesPT(): void {
    this.salvarFiltrosPT({ minhas_pendencias: true, aguardando_minha_avaliacao: true, meus_planos: false });
    this.router.navigate(['gestao', 'plano-trabalho-v2']);
  }

  irParaAvaliacoesPE(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2'], { queryParams: { origem: 'avaliacao-pendente' } });
  }

  irParaCiencias(): void {
    this.router.navigate(['gestao', 'plano-entrega-v2', 'ciencias']);
  }

  private salvarFiltrosPT(filtros: Record<string, unknown>): void {
    this.filterStorage.save(chaveFiltrosPlanoTrabalho(this.auth.usuario?.id), filtros);
  }
}
