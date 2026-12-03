import { ChangeDetectionStrategy, Component, Input } from '@angular/core';
import { CommonModule } from '@angular/common';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';

/**
 * Wrapper do tooltip **informativo** do govbr-ds (`br-tooltip`).
 *
 * Gatilho `br-icon` com `fas fa-info-circle` no slot `trigger` e o texto no slot
 * `content`, dentro de `.tooltip-conteudo` (o `br-tooltip` não expõe prop de
 * largura, então a limitação de 300px vive no SCSS deste componente).
 *
 * Escopo: apenas tooltips informativos (o "i" de informação). `title` de ícones
 * decorativos, botões e `br-tag` seguem com seu próprio tratamento.
 *
 * ```html
 * <br-info-tooltip [texto]="tooltips.meta_valor"></br-info-tooltip>
 * ```
 */
@Component({
  selector: 'br-info-tooltip',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule],
  templateUrl: './br-info-tooltip.component.html',
  styleUrl: './br-info-tooltip.component.scss',
})
export class BrInfoTooltipComponent {
  /** Texto exibido no tooltip. Obrigatório. */
  @Input({ required: true }) texto!: string;

  /** Densidade visual repassada ao `br-tooltip`. */
  @Input() density: 'small' | 'medium' | 'large' = 'small';

  /** Posição em relação ao gatilho. Omitida, mantém o default do govbr-ds (`top`). */
  @Input() position?: 'top' | 'bottom' | 'left' | 'right';

  /** Classes do ícone-gatilho. Por padrão, o "i" de informação. */
  @Input() iconeClasse = 'fas fa-info-circle';

  /** Rótulo acessível do gatilho, derivado do texto quando não informado. */
  @Input() ariaLabel?: string;

  get rotuloAcessivel(): string {
    return this.ariaLabel ?? this.texto;
  }
}
