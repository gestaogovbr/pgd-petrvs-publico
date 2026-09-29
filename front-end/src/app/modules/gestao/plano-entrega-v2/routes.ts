import { Routes } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { authTenantVersionInterceptor, errorInterceptor } from 'src/app/v2/infra/http/interceptors';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { PlanoEntregaApiClient } from './infra/plano-entrega-api.client';
import { UnidadeService } from 'src/app/v2/services/unidade.service';
import { ProgramaApiService } from 'src/app/v2/services/programa-api.service';
import { notConsultaGuard } from './guards/not-consulta.guard';

export const routes: Routes = [
  {
    path: '',
    data: { breadcrumb: 'Planos de Entregas' },
    canActivate: [notConsultaGuard],
    providers: [
      provideHttpClient(withInterceptors([authTenantVersionInterceptor, errorInterceptor])),
      BreadcrumbService,
      PlanoEntregaApiClient,
      UnidadeService,
      ProgramaApiService,
    ],
    children: [
      {
        path: '',
        loadComponent: () => import('./ui/list.page').then(m => m.PlanoEntregaV2ListPage),
      },
      {
        path: 'novo',
        data: { breadcrumb: 'Novo' },
        loadComponent: () => import('./ui/new.page').then(m => m.PlanoEntregaV2NewPage),
      },
      {
        path: 'acompanhamento-especial',
        data: { breadcrumb: 'Acompanhamento Especial' },
        loadComponent: () => import('./ui/acompanhamento-especial.page').then(m => m.PlanoEntregaV2AcompanhamentoEspecialPage),
      },
      {
        path: 'ciencias',
        data: { breadcrumb: 'Ciências de Alteração' },
        loadComponent: () => import('./ui/ciencias.page').then(m => m.PlanoEntregaV2CienciasPage),
      },
      {
        path: 'editar/:id',
        data: { breadcrumb: 'Editar' },
        loadComponent: () => import('./ui/edit.page').then(m => m.PlanoEntregaV2EditPage),
      },
      {
        path: 'consultar/:id',
        data: { breadcrumb: 'Consultar' },
        loadComponent: () => import('./ui/show.page').then(m => m.PlanoEntregaV2ShowPage),
      },
      {
        path: 'consultar/:peId/entrega/:entregaId',
        data: { breadcrumb: 'Entrega' },
        loadComponent: () => import('./ui/entrega.page').then(m => m.PlanoEntregaV2EntregaPage),
      },
    ],
  },
];
