import { ChangeDetectionStrategy, Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { WebcomponentsAngularModule } from '@govbr-ds/webcomponents-angular';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';

@Component({
  selector: 'app-plano-entrega-v2-show-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, WebcomponentsAngularModule, BreadcrumbComponent],
  template: `
    <div class="br-mainpanel">
      <app-breadcrumb />
      <div class="br-card mt-3">
        <div class="card-content text-center py-5">
          <i class="fas fa-hard-hat fa-3x text-muted mb-3"></i>
          <h3>Plano de Entregas — Visualização</h3>
          <p class="text-muted">Esta tela está em construção (WIP).</p>
        </div>
      </div>
    </div>
  `,
})
export class PlanoEntregaV2ShowPage {}
