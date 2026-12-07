import { Injectable } from '@angular/core';

export type MessageState = 'success' | 'danger' | 'warning' | 'info';

export interface MessageOptions {
  /** When true, `message` is treated as HTML and rendered in the message-body slot. */
  html?: boolean;
}

type PopoverElement = HTMLElement & {
  showPopover?: () => void;
  hidePopover?: () => void;
};

const AUTO_REMOVE_MS = 6000;
const AUTO_REMOVE_HTML_MS = 10000;
const CONTAINER_ID = 'messageContainer';

@Injectable({ providedIn: 'root' })
export class MessageService {
  private container: HTMLElement | null = null;

  show(message: string, state: MessageState, title?: string, options?: MessageOptions) {
    const container = this.prepararContainer();
    const el = options?.html
      ? this.criarMensagemHtml(message, state, title)
      : this.criarMensagem(message, state, title);
    container.appendChild(el);
    this.agendarRemocao(el, options?.html ? AUTO_REMOVE_HTML_MS : AUTO_REMOVE_MS);
  }

  success(message: string, title?: string, options?: MessageOptions) {
    this.show(message, 'success', title, options);
  }
  error(message: string, title?: string, options?: MessageOptions) {
    this.show(message, 'danger', title, options);
  }
  warning(message: string, title?: string, options?: MessageOptions) {
    this.show(message, 'warning', title, options);
  }
  info(message: string, title?: string, options?: MessageOptions) {
    this.show(message, 'info', title, options);
  }

  /**
   * Cria o `<br-message>` via API do DOM (setAttribute), sem interpolar HTML.
   * O browser trata os valores como texto puro — não há risco de injeção nem
   * necessidade de escapar manualmente.
   */
  private criarMensagem(message: string, state: MessageState, title?: string): HTMLElement {
    const el = document.createElement('br-message');
    el.setAttribute('state', state);
    el.setAttribute('message', message);
    if (title) el.setAttribute('message-title', title);
    el.setAttribute('is-closable', 'true');
    el.setAttribute('auto-remove', 'true');
    return el;
  }

  /**
   * Cria o `<br-message>` com HTML no slot `message-body` (ex.: links de download
   * de relatórios gerados). O atributo `message` fica com um espaço não vazio para
   * preservar o layout padrão do componente; o conteúdo do slot substitui o texto.
   *
   * O HTML aqui é intencional e vem de templates controlados pela própria
   * aplicação — não passe conteúdo de usuário/servidor por este caminho.
   */
  private criarMensagemHtml(messageHtml: string, state: MessageState, title?: string): HTMLElement {
    const el = this.criarMensagem(' ', state, title);

    const body = document.createElement('span');
    body.slot = 'message-body';
    body.innerHTML = messageHtml;
    el.appendChild(body);

    return el;
  }

  /**
   * Remove o toast quando o usuário fecha manualmente ou após o tempo limite,
   * cancelando o timer no fechamento manual para não deixar callback pendente.
   */
  private agendarRemocao(el: HTMLElement, timeoutMs: number = AUTO_REMOVE_MS): void {
    const timer = setTimeout(() => el.remove(), timeoutMs);
    el.addEventListener('brDidClose', () => {
      clearTimeout(timer);
      el.remove();
    });
  }

  /**
   * Obtém o container de toasts, posiciona-o no contexto ativo e o promove ao top layer.
   *
   * Quando há um modal aberto via `<dialog>.showModal()`, o restante do documento fica
   * inerte (inclusive popovers no top layer) — o texto do toast não seria selecionável.
   * Para escapar da inércia, o container é anexado como descendente do dialog modal
   * ativo (na flat tree). Sem modal aberto, fica no body.
   */
  private prepararContainer(): HTMLElement {
    const container = this.criarOuRecuperarContainer();
    const alvo = this.dialogModalAtivo() ?? document.body;

    if (container.parentElement !== alvo) {
      alvo.appendChild(container); // mover popover fecha-o; reabrimos abaixo
    }

    this.ensureTopLayer(container);
    return container;
  }

  private criarOuRecuperarContainer(): HTMLElement {
    if (!this.container || !this.container.isConnected) {
      this.container = document.getElementById(CONTAINER_ID) ?? this.createContainer();
    }
    return this.container;
  }

  /**
   * Dialog modal ativo (top layer), se houver — seja no light DOM (DialogService
   * legado) ou dentro do shadowRoot de um br-scrim (modais v2).
   *
   * O top layer é uma pilha global única do browser e não expõe sua ordem via API.
   * Quando houver mais de um modal (cenário raro neste app), assumimos o último
   * encontrado como o topo — heurística suficiente, já que só um modal é
   * interativo por vez.
   */
  private dialogModalAtivo(): HTMLElement | null {
    return this.coletarDialogsModais().at(-1) ?? null;
  }

  /**
   * Coleta todos os dialogs modais abertos, atravessando o light DOM e os
   * shadowRoots dos br-scrim (que renderizam o `<dialog>` internamente).
   */
  private coletarDialogsModais(): HTMLDialogElement[] {
    const light = Array.from(document.querySelectorAll<HTMLDialogElement>('dialog[open]'));
    const emScrims = Array.from(document.querySelectorAll('br-scrim'))
      .map(scrim => scrim.shadowRoot?.querySelector<HTMLDialogElement>('dialog[open]'))
      .filter((d): d is HTMLDialogElement => !!d);

    return [...light, ...emScrims].filter(d => this.isModal(d));
  }

  private isModal(dialog: HTMLDialogElement): boolean {
    return typeof dialog.matches === 'function' && dialog.matches(':modal');
  }

  private createContainer(): HTMLElement {
    const div = document.createElement('div');
    div.id = CONTAINER_ID;
    // Popover (top layer): garante que os toasts fiquem ACIMA de modais/scrims que
    // usam <dialog>.showModal() (top layer), onde z-index do DOM normal não alcança.
    div.setAttribute('popover', 'manual');
    div.style.cssText = [
      'position:fixed',
      'top:1rem',
      'right:1rem',
      'left:auto',
      'bottom:auto',
      'margin:0',
      'padding:0',
      'border:0',
      'background:transparent',
      'overflow:visible',
      'z-index:9999',
      'display:flex',
      'flex-direction:column',
      'gap:0.5rem',
      'min-width:320px',
      'max-width:480px',
    ].join(';');
    document.body.appendChild(div);
    this.container = div;
    return div;
  }

  /**
   * (Re)promove o container ao TOPO do top layer. Reabre sempre (hide+show) para
   * garantir que o toast fique acima de modais promovidos depois dele (ex.: ao
   * reabrir um modal, seu <dialog> entraria no top layer após o popover).
   * Tolerante a browsers sem Popover API.
   */
  private ensureTopLayer(container: HTMLElement): void {
    const el = container as PopoverElement;
    if (typeof el.showPopover !== 'function') return;
    try {
      if (el.matches(':popover-open')) el.hidePopover?.();
      el.showPopover();
    } catch {
      // ambiente sem suporte a :popover-open — ignora, cai no z-index padrão
    }
  }
}
