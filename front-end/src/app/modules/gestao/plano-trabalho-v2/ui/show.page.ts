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
import { Consolidacao, ConsolidacaoStatus, ConsolidacaoStatusGroups, ContribuicaoExecucao, PlanoTrabalho, PlanoTrabalhoEntrega, getPlanoEntregaInfo, planoTrabalhoStatusLabel } from "../domain/types";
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
import { ContribuicaoFormComponent } from "./components/contribuicao-form.component";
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

  readonly PlanoStatus = PlanoTrabalhoStatus;
  readonly ConsolidacaoStatus = ConsolidacaoStatus;

  readonly totalForcaTrabalho = computed(() =>
    (this.planoTrabalho()?.entregas ?? []).reduce((sum, e) => sum + (Number(e.forca_trabalho) || 0), 0)
  );

  totalEsforcoExecutado(consolidacao: Consolidacao): number {
    return (consolidacao.contribuicoes ?? []).reduce(
      (sum, c) => sum + (Number(this.facade.getEsforcoExecutado(consolidacao.id, c)) || 0),
      0,
    );
  }

  esforcoExecutadoDiverge(consolidacao: Consolidacao): boolean {
    return this.totalEsforcoExecutado(consolidacao) !== this.totalForcaTrabalho();
  }

  chPlanejada(contribuicao: ContribuicaoExecucao): number | null {
    return contribuicao.plano_trabalho_entrega?.forca_trabalho ?? null;
  }

  solicitarConclusao(consolidacao: Consolidacao): void {
    if (this.esforcoExecutadoDiverge(consolidacao)) {
      this.facade.iniciarJustificativaCargaHoraria(consolidacao, this.totalEsforcoExecutado(consolidacao));
      return;
    }
    this.facade.concluirConsolidacao(consolidacao);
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

  todasContribuicoesRegistradas(consolidacao: Consolidacao): boolean {
    const contribuicoes = consolidacao.contribuicoes ?? [];
    if (!contribuicoes.length) return false;
    return contribuicoes.every(c => c.registrado_at !== null);
  }

  podeAdicionarContribuicao(consolidacao: Consolidacao): boolean {
    const plano = this.planoTrabalho();
    if (!plano) return false;
    return this.consolidacaoPolicy.podeGerenciarContribuicoes(plano, consolidacao)
      && this.formContribuicaoConsolidacaoId() !== consolidacao.id;
  }

  mostrarRodapeRegistro(consolidacao: Consolidacao): boolean {
    return this.podeConcluirConsolidacao(consolidacao);
  }

  podeConcluirConsolidacao(consolidacao: Consolidacao): boolean {
    const plano = this.planoTrabalho();
    if (!plano) return false;
    return this.consolidacaoPolicy.podeRegistrar(plano, consolidacao)
      && consolidacao.status === ConsolidacaoStatus.INCLUIDO
      && this.todasContribuicoesRegistradas(consolidacao);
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
    if (consolidacao.status === ConsolidacaoStatus.INCLUIDO && this.todasContribuicoesRegistradas(consolidacao)) {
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

  getPlanoEntregaInfo(e: PlanoTrabalhoEntrega | ContribuicaoExecucao): { plano: string; entrega: string } {
    return getPlanoEntregaInfo(e);
  }

  abrirFormContribuicao(consolidacao: Consolidacao): void {
    this.formContribuicaoConsolidacaoId.set(consolidacao.id);
  }

  fecharFormContribuicao(): void {
    this.formContribuicaoConsolidacaoId.set(null);
  }

  onContribuicaoSalva(): void {
    this.formContribuicaoConsolidacaoId.set(null);
    this.facade.loadConsolidacoes();
    this.message.success('Contribuição incluída com sucesso.');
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
