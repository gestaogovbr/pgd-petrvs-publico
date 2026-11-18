import { TestBed } from '@angular/core/testing';
import { HttpClientTestingModule, HttpTestingController } from '@angular/common/http/testing';

import { PlanoEntregaApiClient } from './plano-entrega-api.client';
import { GlobalsService } from 'src/app/services/globals.service';
import { SKIP_ERROR_MESSAGE } from 'src/app/v2/http/tokens';
/**
 * O envio para homologação tem a mensagem de erro exibida no modal de confirmação,
 * por isso a requisição deve ser marcada com `SKIP_ERROR_MESSAGE` (evita o toast
 * global duplicado). As demais ações mantêm o toast.
 */
describe('PlanoEntregaApiClient (SKIP_ERROR_MESSAGE)', () => {
  let client: PlanoEntregaApiClient;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [HttpClientTestingModule],
      providers: [
        PlanoEntregaApiClient,
        { provide: GlobalsService, useValue: { servidorURL: 'https://servidor' } },
      ],
    });

    client = TestBed.inject(PlanoEntregaApiClient);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('marca o envio para homologação para não exibir o toast de erro', () => {
    client.enviarHomologacao('pe-1').subscribe();

    const req = http.expectOne('https://servidor/api/v2/plano-entrega/pe-1/enviar-homologacao');
    expect(req.request.method).toBe('PATCH');
    expect(req.request.context.get(SKIP_ERROR_MESSAGE)).toBeTrue();
    req.flush({ success: true });
  });

  it('mantém o toast nas demais ações', () => {
    client.homologar('pe-1').subscribe();

    const req = http.expectOne('https://servidor/api/v2/plano-entrega/pe-1/homologar');
    expect(req.request.context.get(SKIP_ERROR_MESSAGE)).toBeFalse();
    req.flush({ success: true });
  });

  it('create mapeia a resposta incluindo versao_tela definida pelo backend', () => {
    let resultado: { versao_tela?: number } | undefined;
    client.create({} as never).subscribe(r => (resultado = r));

    const req = http.expectOne('https://servidor/api/v2/plano-entrega');
    expect(req.request.method).toBe('POST');
    req.flush({ success: true, data: { versao_tela: 2 } });

    expect(resultado?.versao_tela).toBe(2);
  });

  it('getLegado e getEntregaLegado consultam os endpoints de dados legado', () => {
    let plano: unknown;
    let entrega: unknown;
    client.getLegado('pe-1').subscribe(r => (plano = r));
    client.getEntregaLegado('pe-1', 'ent-1').subscribe(r => (entrega = r));

    const reqPlano = http.expectOne('https://servidor/api/v2/plano-entrega/pe-1/legado');
    const reqEntrega = http.expectOne('https://servidor/api/v2/plano-entrega/pe-1/entrega/ent-1/legado');
    expect(reqPlano.request.method).toBe('GET');
    expect(reqEntrega.request.method).toBe('GET');
    reqPlano.flush({ success: true, data: { criador_nome: 'Ana' } });
    reqEntrega.flush({ success: true, data: { catalogo_nome: 'Meta' } });

    expect(plano).toEqual({ criador_nome: 'Ana' });
    expect(entrega).toEqual({ catalogo_nome: 'Meta' });
  });

  it('RN23-RN27 - updateEntrega mantém o toast para exibir a mensagem 422 de alteração de datas', () => {
    client.updateEntrega('pe-1', 'ent-1', {} as never).subscribe({ error: () => {} });

    const req = http.expectOne('https://servidor/api/v2/plano-entrega/pe-1/entrega/ent-1');
    expect(req.request.method).toBe('PUT');
    expect(req.request.context.get(SKIP_ERROR_MESSAGE)).toBeFalse();
    req.flush({ error: 'msg' }, { status: 422, statusText: 'Unprocessable Entity' });
  });
});
