import { ChangeDetectionStrategy, Component, input } from '@angular/core';

/**
 * Chevron rotativo usado nos cabeçalhos dos blocos recolhíveis da tela de Entrega.
 * Gira 180° quando `expanded` é verdadeiro, indicando o estado aberto/fechado.
 */
@Component({
  selector: 'app-collapse-chevron',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './collapse-chevron.component.html',
  styleUrl: './collapse-chevron.component.scss',
})
export class CollapseChevronComponent {
  readonly expanded = input<boolean>(false);
}
