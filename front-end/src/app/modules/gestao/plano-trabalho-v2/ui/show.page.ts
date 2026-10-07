import { CommonModule } from "@angular/common";
import { Component, ChangeDetectionStrategy, OnInit, DestroyRef, inject, signal, computed } from "@angular/core";
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from "src/app/v2/components/breadcrumb/breadcrumb.component";
import { VoltarNavegacaoService } from "src/app/v2/services/voltar-navegacao.service";
import { ActivatedRoute, Router } from "@angular/router";
import { filter, map, take } from "rxjs";
import { takeUntilDestroyed } from "@angular/core/rxjs-interop";
import { PlanoApiClient } from "../infra/plano-api.client";
import { ArquivarPlanoUseCase } from "../application/arquivar-plano.usecase";
import { EncerrarPlanoUseCase } from "../application/encerrar-plano.usecase";
import { Consolidacao, ConsolidacaoStatus, ConsolidacaoStatusGroups, PlanoTrabalho, PlanoTrabalhoEntrega, getPlanoEntregaInfo, planoTrabalhoStatusLabel } from "../domain/types";
import { PlanoTrabalhoStatus, PlanoTrabalhoStatusGroups } from "src/app/models/plano-trabalho.model";
import { AuthService } from "src/app/services/auth.service";
import { UnidadeService } from "src/app/v2/services/unidade.service";
import { PlanoTrabalhoPolicy } from "../application/plano-trabalho.policy";
import { ConsolidacaoPolicy } from "../application/consolidacao.policy";
import { ConsolidacaoFacade } from "../application/consolidacao.facade";
import { BreadcrumbService } from "src/app/v2/components/breadcrumb/breadcrumb.service";
import { MessageService } from "src/app/v2/services/message.service";
import { AssinarPlanoUseCase } from "../application/assinar-plano.usecase";
import { ConsolidacaoAvaliacoesComponent } from "./components/consolidacao-avaliacoes.component";
import { ConsolidacaoOcorrenciasComponent } from "./components/consolidacao-ocorrencias.component";
import { ContribuicaoFormComponent, ContribuicaoSalva } from "./components/contribuicao-form.component";
import { TextoColapsavelComponent } from "src/app/v2/components/texto-colapsavel/texto-colapsavel.component";
import { BrTextareaResizeVerticalDirective } from "./br-textarea-resize-vertical.directive";

@Component({
  selector: 'app-plano-trabalho-v2-show-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule, BreadcrumbComponent, ConsolidacaoAvaliacoesComponent, ConsolidacaoOcorrenciasComponent, ContribuicaoFormComponent, TextoColapsavelComponent, BrTextareaResizeVerticalDirective],
  templateUrl: './show.page.html',
  styleUrl: './show.page.scss'
})
export class PlanoTrabalhoV2ShowPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(PlanoApiClient);
  private readonly router = inject(Router);
  private readonly voltarNav = inject(VoltarNavegacaoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly auth = inject(AuthService);
  private readonly unidadeService = inject(UnidadeService);

  private readonly arquivarPlanoUC = inject(ArquivarPlanoUseCase);
  private readonly encerrarPlanoUC = inject(EncerrarPlanoUseCase);

  private readonly breadcrumb = inject(BreadcrumbService);
  private readonly message = inject(MessageService);

  readonly policy = inject(PlanoTrabalhoPolicy);
  readonly consolidacaoPolicy = inject(ConsolidacaoPolicy);
  readonly facade = inject(ConsolidacaoFacade);
  readonly assinatura = inject(AssinarPlanoUseCase);

  readonly planoTrabalho = signal<PlanoTrabalho | null>(null);
  readonly loading = signal(true);
  readonly error = signal<string | null>(null);
  readonly encerrando = signal(false);
  readonly justificativaEncerramento = signal('');
  readonly formContribuicaoConsolidacaoId = signal<string | null>(null);
  readonly justificativaEsforco = signal('');
  readonly justificativaEsforcoPendente = signal<{ consolidacao: Consolidacao; entrega: PlanoTrabalhoEntrega } | null>(null);

  private readonly cargaHorariaCompleta = 100;
  private readonly toleranciaCargaHoraria = 0.01;

  readonly PlanoStatus = PlanoTrabalhoStatus;
  readonly ConsolidacaoStatus = ConsolidacaoStatus;

  readonly totalForcaTrabalho = computed(() =>
    (this.planoTrabalho()?.entregas ?? []).reduce((sum, e) => sum + (Number(e.forca_trabalho) || 0), 0)
  );

  totalEsforcoExecutado(consolidacao: Consolidacao): number {
    const entregas = this.planoTrabalho()?.entregas ?? [];
    return entregas.reduce(
      (sum, e) => sum + (Number(this.facade.getEsforcoExecutado(consolidacao.id, e)) || 0),
      0,
    );
  }

  esforcoExecutadoDiverge(consolidacao: Consolidacao): boolean {
    return this.totalEsforcoExecutado(consolidacao) !== this.totalForcaTrabalho();
  }
  ngOnInit(): void {
    this.route.paramMap.pipe(
      map(params => params.get('id')),
      filter(id => !!id),
      take(1),
      takeUntilDestroyed(this.destroyRef)
    ).subscribe(id => {
      this.api.getById(id!).subscribe({
        next: (plano) => {
          this.planoTrabalho.set(plano);
          this.breadcrumb.setLastLabel(`Plano nº ${plano.numero}`);
          this.loading.set(false);
          this.facade.registerEntregaEsforcoAtualizado((entregaId, esforco) => {
            this.planoTrabalho.update(p => {
              const entrega = p?.entregas?.find(e => e.id === entregaId);
              if (!entrega) {
                return p;
              }
              entrega.esforco_executado = esforco;
              return p;
            });
          });
          this.assinatura.init(plano, plano.entregas || []);
          const atualizarPlanoNaTela = () => {
            this.api.getById(plano.id).subscribe(updated => {
              this.planoTrabalho.set(updated);
              this.assinatura.init(updated, updated.entregas || []);
            });
          };
          this.assinatura.onAfterAssinar = () => {
            atualizarPlanoNaTela();
            this.facade.loadConsolidacoes();
            this.facade.loadDispensas();
          };
          this.facade.init(plano.id, atualizarPlanoNaTela);
          this.route.fragment.pipe(take(1)).subscribe(f => {
            if (f) setTimeout(() => document.getElementById(f)?.scrollIntoView({ behavior: 'smooth' }), 300);
          });
        },
        error: () => {
          this.error.set('Erro ao carregar o plano de trabalho.');
          this.loading.set(false);
        }
      });
    });
  }

  // --- Autorização ---

  podeVisualizarConsolidacoes(): boolean {
    const plano = this.planoTrabalho();
    if (!plano) return false;
    const status = this.assinatura.plano()?.status || plano.status;
    return PlanoTrabalhoStatusGroups.comExecucaoVisivel.includes(status);
  }

  todasEntregasComAtividade(consolidacao: Consolidacao): boolean {
    const entregas = this.planoTrabalho()?.entregas ?? [];
    if (!entregas.length) return false;
    return entregas.every(e => this.facade.getAtividade(consolidacao, e.id) !== null);
  }

  mostrarRodapeRegistro(consolidacao: Consolidacao): boolean {
    const plano = this.planoTrabalho();
    if (!plano) return false;
    const podeAdicionar = this.consolidacaoPolicy.podeGerenciarContribuicoes(plano, consolidacao)
      && this.formContribuicaoConsolidacaoId() !== consolidacao.id;
    return podeAdicionar || this.podeConcluirConsolidacao(consolidacao);
  }

  podeConcluirConsolidacao(consolidacao: Consolidacao): boolean {
    const plano = this.planoTrabalho();
    if (!plano) return false;
    return this.consolidacaoPolicy.podeRegistrar(plano, consolidacao)
      && consolidacao.status === ConsolidacaoStatus.INCLUIDO
      && this.todasEntregasComAtividade(consolidacao);
  }

  podeReabrirConsolidacao(consolidacao: Consolidacao): boolean {
    const plano = this.planoTrabalho();
    if (!plano) return false;
    if (plano.status !== PlanoTrabalhoStatus.ATIVO && !plano.encerrado_at) return false;
    if (plano.encerrado_at && new Date(consolidacao.data_inicio) > new Date(plano.encerrado_at)) return false;
    return ConsolidacaoStatusGroups.reabrivel.includes(consolidacao.status)
      && !consolidacao.avaliacoes?.length
      && (plano.usuario_id === this.auth.usuario?.id
        || this.unidadeService.isGestorUnidade(plano.unidade_id));
  }

  // --- Labels / Display ---

  statusLabel(value: PlanoTrabalhoStatus | undefined): string {
    return planoTrabalhoStatusLabel(value, this.planoTrabalho()!);
  }

  statusConsolidacaoLabel(value: ConsolidacaoStatus | undefined): string {
    const labels: Record<ConsolidacaoStatus, string> = {
      INCLUIDO: 'Aguardando Registro',
      CONCLUIDO: 'Aguardando Avaliação',
      AVALIADO: 'Avaliado',
    };
    return value ? (labels[value] ?? value) : '-';
  }

  statusConsolidacaoDisplay(consolidacao: Consolidacao): string {
    if (this.facade.isDispensada(consolidacao.id)) {
      return 'Dispensado';
    }
    const plano = this.planoTrabalho();
    if (plano?.encerrado_at && new Date(consolidacao.data_inicio) > new Date(plano.encerrado_at)) {
      return 'Encerrado antecipadamente';
    }
    if (consolidacao.status === ConsolidacaoStatus.INCLUIDO && this.todasEntregasComAtividade(consolidacao)) {
      return 'Registro incluído';
    }
    if (consolidacao.status === ConsolidacaoStatus.CONCLUIDO && consolidacao.avaliacoes?.length === 1 && consolidacao.avaliacoes[0].recurso) {
      return 'Aguardando Reavaliação';
    }
    if (consolidacao.status === ConsolidacaoStatus.AVALIADO && consolidacao.avaliacoes?.length > 1) {
      return 'Reavaliado';
    }
    return this.statusConsolidacaoLabel(consolidacao.status);
  }

  getPlanoEntregaInfo(e: PlanoTrabalhoEntrega): { plano: string; entrega: string } {
    return getPlanoEntregaInfo(e);
  }

  abrirFormContribuicao(consolidacao: Consolidacao): void {
    this.formContribuicaoConsolidacaoId.set(consolidacao.id);
  }

  fecharFormContribuicao(): void {
    this.formContribuicaoConsolidacaoId.set(null);
  }

  onContribuicaoSalva(resultado: ContribuicaoSalva): void {
    const { entrega, justificativa } = resultado;
    this.planoTrabalho.update(plano => {
      if (!plano) return plano;
      plano.entregas = [...(plano.entregas ?? []), entrega];
      if (justificativa) {
        plano.justificativa = justificativa;
      }
      return plano;
    });
    this.formContribuicaoConsolidacaoId.set(null);
    this.message.success('Contribuição incluída com sucesso.');
  }

  solicitarConfirmacaoAtividade(consolidacao: Consolidacao, entrega: PlanoTrabalhoEntrega): void {
    const total = this.totalEsforcoProjetado(consolidacao, entrega);
    const forca = this.totalForcaTrabalho();
    const diverge = Math.abs(total - this.cargaHorariaCompleta) >= this.toleranciaCargaHoraria
      || Math.abs(forca - this.cargaHorariaCompleta) >= this.toleranciaCargaHoraria;
    if (!diverge) {
      this.facade.confirmarAtividade(consolidacao, entrega);
      return;
    }
    this.justificativaEsforco.set(this.planoTrabalho()?.justificativa ?? '');
    this.justificativaEsforcoPendente.set({ consolidacao, entrega });
  }

  totalEsforcoJustificativa(): number {
    const pendente = this.justificativaEsforcoPendente();
    if (!pendente) return this.cargaHorariaCompleta;
    const executado = this.totalEsforcoProjetado(pendente.consolidacao, pendente.entrega);
    if (Math.abs(executado - this.cargaHorariaCompleta) >= this.toleranciaCargaHoraria) {
      return executado;
    }
    return this.totalForcaTrabalho();
  }

  cancelarJustificativaEsforco(): void {
    this.justificativaEsforcoPendente.set(null);
    this.justificativaEsforco.set('');
  }

  confirmarJustificativaEsforco(): void {
    const pendente = this.justificativaEsforcoPendente();
    const justificativa = this.justificativaEsforco().trim();
    if (!pendente || !justificativa) return;
    this.facade.confirmarAtividade(pendente.consolidacao, pendente.entrega, justificativa);
    this.planoTrabalho.update(plano => {
      if (!plano) return plano;
      plano.justificativa = justificativa;
      return plano;
    });
    this.cancelarJustificativaEsforco();
  }

  private totalEsforcoProjetado(consolidacao: Consolidacao, entrega: PlanoTrabalhoEntrega): number {
    const entregas = this.planoTrabalho()?.entregas ?? [];
    return entregas.reduce((sum, item) => {
      if (item.id === entrega.id) {
        return sum + this.facade.getEsforcoExecutado(consolidacao.id, entrega);
      }
      return sum + (Number(this.facade.getEsforcoExecutado(consolidacao.id, item)) || 0);
    }, 0);
  }

  excluirContribuicao(consolidacao: Consolidacao, entrega: PlanoTrabalhoEntrega): void {
    const plano = this.planoTrabalho();
    if (!plano || !entrega.id) return;
    this.facade.confirmacaoPendente.set({
      titulo: 'Excluir Contribuição',
      mensagem: 'Deseja realmente excluir esta contribuição?',
      onConfirmar: () => {
        this.api.deleteEntrega(plano.id, entrega.id, consolidacao.id).subscribe(() => {
          this.planoTrabalho.update(atual => {
            if (!atual) return atual;
            atual.entregas = (atual.entregas ?? []).filter(e => e.id !== entrega.id);
            return atual;
          });
          this.facade.loadConsolidacoes();
          this.message.success('Contribuição excluída com sucesso.');
        });
      }
    });
  }

  // --- Navegação ---

  voltar() {
    this.voltarNav.voltar('/gestao/plano-trabalho-v2');
  }

  editarPlano() {
    const id = this.planoTrabalho()?.id;
    if (id) this.router.navigate(['gestao', 'plano-trabalho-v2', 'editar', id]);
  }

  irParaTcr() {
    const id = this.planoTrabalho()?.id;
    if (!id) return;
    if (this.planoTrabalho()?.documento_id || this.assinatura.temTcrAtivo()) {
      this.router.navigate(['gestao', 'plano-trabalho-v2', 'tcr', id]);
    } else {
      this.assinatura.gerarDocumento(() =>
        this.router.navigate(['gestao', 'plano-trabalho-v2', 'tcr', id])
      );
    }
  }

  verTcr() {
    const id = this.planoTrabalho()?.id;
    if (id) this.router.navigate(['gestao', 'plano-trabalho-v2', 'tcr', id]);
  }

  arquivarPlano() {
    const plano = this.planoTrabalho();
    if (!plano) return;
    this.facade.confirmacaoPendente.set({
      titulo: 'Arquivar Plano de Trabalho',
      mensagem: 'Ao arquivar este Plano de Trabalho, ele será removido da tela, ficando disponível apenas quando consultado. Deseja confirmar?',
      onConfirmar: () => {
        this.arquivarPlanoUC.execute(plano.id).subscribe({
          next: () => {
            this.api.getById(plano.id).subscribe(atualizado => {
              this.planoTrabalho.set(atualizado);
              this.message.success('Plano de trabalho arquivado com sucesso.');
            });
          }
        });
      }
    });
  }

  desarquivarPlano() {
    const plano = this.planoTrabalho();
    if (!plano) return;
    this.facade.confirmacaoPendente.set({
      titulo: 'Desarquivar Plano de Trabalho',
      mensagem: 'Ao desarquivar este Plano de Trabalho, ele voltará a ser exibido na listagem. Deseja confirmar?',
      onConfirmar: () => {
        this.api.unarchive(plano.id).subscribe({
          next: () => {
            this.api.getById(plano.id).subscribe(atualizado => {
              this.planoTrabalho.set(atualizado);
              this.message.success('Plano de trabalho desarquivado com sucesso.');
            });
          }
        });
      }
    });
  }

  encerrarPlano() {
    this.encerrando.set(true);
    this.justificativaEncerramento.set('');
  }

  cancelarEncerramento() {
    this.encerrando.set(false);
    this.justificativaEncerramento.set('');
  }

  confirmarEncerramento() {
    const plano = this.planoTrabalho();
    const justificativa = this.justificativaEncerramento().trim();
    if (!plano || !justificativa) return;
    this.encerrarPlanoUC.execute(plano.id, justificativa).subscribe({
      next: (atualizado) => {
        this.planoTrabalho.set(atualizado);
        if (atualizado.consolidacoes) this.facade.consolidacoes.set(atualizado.consolidacoes as any);
        this.encerrando.set(false);
        this.justificativaEncerramento.set('');
      }
    });
  }
}
