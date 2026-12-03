import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { Iniciais } from '../../application/iniciais';

/**
 * Avatar circular com as iniciais derivadas do nome.
 *
 * Substitui o markup de avatar repetido nas telas de Plano de Entrega v2:
 * círculo azul de 28px exibindo as iniciais (`Iniciais.iniciais`) e o nome
 * completo como `title` (ou um título customizado via `titulo`).
 */
@Component({
  selector: 'avatar-iniciais',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './avatar-iniciais.component.html',
  styleUrl: './avatar-iniciais.component.scss',
})
export class AvatarIniciaisComponent {
  readonly nome = input.required<string>();

  /** Texto do `title`; quando ausente, usa o próprio `nome`. */
  readonly titulo = input<string | null>(null);

  readonly iniciais = computed(() => Iniciais.iniciais(this.nome()));
}
