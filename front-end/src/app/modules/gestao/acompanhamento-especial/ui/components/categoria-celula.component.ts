import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  HostListener,
  inject,
  input,
  output,
  signal,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { DialogService } from 'src/app/services/dialog.service';
import { MessageService } from 'src/app/v2/services/message.service';
import { AcompanhamentoEspecialApiClient } from '../../infra/acompanhamento-especial-api.client';
import {
  ACOMPANHAMENTO_CATEGORIA_DUPLICADA,
  ACOMPANHAMENTO_CRIAR_CATEGORIA,
  ACOMPANHAMENTO_SELECIONE,
  ACOMPANHAMENTO_SEM_CATEGORIA,
  CategoriaTematica,
  NOME_CATEGORIA_MAX,
} from '../../domain/types';

@Component({
  selector: 'acompanhamento-categoria-celula',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule],
  templateUrl: './categoria-celula.component.html',
  styleUrls: ['./categoria-celula.component.scss'],
})
export class CategoriaCelulaComponent {
  private readonly api = inject(AcompanhamentoEspecialApiClient);
  private readonly dialog = inject(DialogService);
  private readonly message = inject(MessageService);
  private readonly host = inject(ElementRef<HTMLElement>);

  readonly entregaId = input.required<string>();
  readonly categoriaId = input<string | null>(null);
  readonly categoriaNome = input<string | null>(null);
  readonly categoriaCor = input<string | null>(null);
  readonly categorias = input<CategoriaTematica[]>([]);

  readonly alterado = output<void>();

  readonly aberto = signal(false);
  readonly criando = signal(false);
  readonly novoNome = signal('');
  readonly renomeandoId = signal<string | null>(null);
  readonly nomeEdicao = signal('');

  readonly selecionarLabel = ACOMPANHAMENTO_SELECIONE;
  readonly semCategoriaLabel = ACOMPANHAMENTO_SEM_CATEGORIA;
  readonly criarLabel = ACOMPANHAMENTO_CRIAR_CATEGORIA;
  readonly maxNome = NOME_CATEGORIA_MAX;

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (!this.host.nativeElement.contains(event.target as Node)) {
      this.fechar();
    }
  }

  toggle(): void {
    this.aberto.update((v) => !v);
    if (!this.aberto()) this.fechar();
  }

  rotulo(): string {
    return this.categoriaNome() || this.selecionarLabel;
  }

  selecionar(categoriaId: string | null): void {
    this.api.associarCategoria(this.entregaId(), categoriaId).subscribe({
      next: () => {
        this.fechar();
        this.alterado.emit();
      },
      error: (err) => this.tratarErro(err),
    });
  }

  iniciarCriacao(): void {
    this.criando.set(true);
    this.novoNome.set('');
  }

  confirmarCriacao(): void {
    const nome = this.novoNome().trim();
    if (!nome) return;
    this.api.criarCategoria(nome, this.entregaId()).subscribe({
      next: () => {
        this.fechar();
        this.alterado.emit();
      },
      error: (err) => this.tratarErro(err, true),
    });
  }

  iniciarRenomear(cat: CategoriaTematica, event: Event): void {
    event.stopPropagation();
    this.renomeandoId.set(cat.id);
    this.nomeEdicao.set(cat.nome);
  }

  confirmarRenomear(event: Event): void {
    event.stopPropagation();
    const id = this.renomeandoId();
    const nome = this.nomeEdicao().trim();
    if (!id || !nome) return;
    this.api.renomearCategoria(id, nome).subscribe({
      next: () => {
        this.renomeandoId.set(null);
        this.alterado.emit();
      },
      error: (err) => this.tratarErro(err, true),
    });
  }

  async excluir(cat: CategoriaTematica, event: Event): Promise<void> {
    event.stopPropagation();
    const ok = await this.dialog.confirm(
      'Excluir categoria',
      `Excluir a categoria "${cat.nome}"? As Entregas associadas passarão a Sem categoria.`,
    );
    if (!ok) return;
    this.api.excluirCategoria(cat.id).subscribe({
      next: () => this.alterado.emit(),
      error: (err) => this.tratarErro(err),
    });
  }

  private fechar(): void {
    this.aberto.set(false);
    this.criando.set(false);
    this.renomeandoId.set(null);
  }

  private tratarErro(err: unknown, duplicata = false): void {
    const raw = err as { error?: { error?: string }; message?: string };
    const msg = raw?.error?.error ?? raw?.message ?? 'Não foi possível concluir a operação.';
    if (duplicata && typeof msg === 'string' && msg.includes('Já existe')) {
      this.message.error(ACOMPANHAMENTO_CATEGORIA_DUPLICADA);
      return;
    }
    this.message.error(typeof msg === 'string' ? msg : ACOMPANHAMENTO_CATEGORIA_DUPLICADA);
  }
}
