import { Routes } from '@angular/router';
import { PlanoEntregaApiClient } from './infra/plano-entrega-api.client';

export const routes: Routes = [
  {
    path: '',
    loadComponent: () => import('./ui/list.page').then(m => m.PlanoEntregaV2ListPage),
    providers: [PlanoEntregaApiClient],
  },
];
