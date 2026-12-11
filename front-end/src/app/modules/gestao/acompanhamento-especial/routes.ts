import { Routes } from '@angular/router';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { AcompanhamentoEspecialFacade } from './application/list.facade';

export const routes: Routes = [
  {
    path: '',
    data: {
      title: 'Acompanhamento Especial',
      breadcrumb: 'Acompanhamento Especial',
    },
    providers: [BreadcrumbService, AcompanhamentoEspecialFacade],
    loadComponent: () =>
      import('./ui/list.page').then((m) => m.AcompanhamentoEspecialPage),
  },
];
