import { ComponentFixture, TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA } from '@angular/core';
import { EntregaDetalhe } from '../../infra/plano-entrega-api.client';

import { EntregaCabecalhoComponent } from './entrega-cabecalho.component';

type CabecalhoEntrega = Pick<EntregaDetalhe, 'numero' | 'nome' | 'meta_valor' | 'tipo_meta' | 'data_inicio' | 'data_fim'>;

/**
 * Testes do cabeçalho padrão da Entrega nos modais (#2681).
 *
 * Renderizam o template real para validar o layout atual (header com o Nº,
 * itens Nome, Meta + Tipo e Execução prevista), o formato de datas e o
 * tratamento de valores nulos/inválidos.
 */
describe('EntregaCabecalhoComponent', () => {
  function entrega(overrides: Partial<CabecalhoEntrega> = {}): CabecalhoEntrega {
    return {
      numero: 7,
      nome: 'Entrega X',
      meta_valor: 200,
      tipo_meta: 'QUANTIDADE' as const,
      data_inicio: '2026-01-15',
      data_fim: '2026-06-30',
      ...overrides,
    };
  }

  function criarComTemplate(entregaValue: ReturnType<typeof entrega>): ComponentFixture<EntregaCabecalhoComponent> {
    TestBed.configureTestingModule({
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    });
    const fixture = TestBed.createComponent(EntregaCabecalhoComponent);
    fixture.componentRef.setInput('entrega', entregaValue);
    return fixture;
  }

  it('cria o componente', () => {
    const fixture = criarComTemplate(entrega());
    expect(fixture.componentInstance).toBeTruthy();
  });

  it('renderiza o header com o Nº e os itens Nome, Meta e Execução prevista', () => {
    const fixture = criarComTemplate(entrega({ meta_valor: 250, tipo_meta: 'PORCENTAGEM' }));
    fixture.detectChanges();

    const texto = fixture.nativeElement.textContent;
    // Nº da entrega no header da lista (propriedade do wrapper Angular,
    // não aparece como atributo nem no light DOM)
    const lista = fixture.nativeElement.querySelector('br-list');
    expect(lista.header).toBe('Entrega #7');
    // Itens
    expect(texto).toContain('Nome');
    expect(texto).toContain('Entrega X');
    expect(texto).toContain('Meta (Percentual)');
    expect(texto).toContain('250\u00A0%');
    expect(texto).toContain('Execução prevista');
    expect(texto).toContain('15/01/2026 a 30/06/2026');
  });

  it('usa o rótulo Quantitativa no rótulo da Meta para QUANTIDADE', () => {
    const fixture = criarComTemplate(entrega());
    fixture.detectChanges();

    const texto = fixture.nativeElement.textContent;
    expect(texto).toContain('Meta (Quantitativa)');
    expect(texto).toContain('200');
  });

  it('formata o período como dd/MM/yyyy a dd/MM/yyyy', () => {
    const fixture = criarComTemplate(entrega());
    fixture.detectChanges();

    expect(fixture.componentInstance.periodo()).toBe('15/01/2026 a 30/06/2026');
  });

  it('exibe "-" quando as datas são nulas', () => {
    const fixture = criarComTemplate(entrega({ data_inicio: null, data_fim: null }));
    fixture.detectChanges();

    expect(fixture.componentInstance.periodo()).toBe('- a -');
    expect(fixture.nativeElement.textContent).toContain('- a -');
  });

  it('formata datas com hora (YYYY-MM-DD HH:mm:ss)', () => {
    const fixture = criarComTemplate(entrega({ data_inicio: '2026-01-15 10:00:00', data_fim: '2026-06-30 18:30:00' }));
    fixture.detectChanges();

    expect(fixture.componentInstance.periodo()).toBe('15/01/2026 a 30/06/2026');
  });

  it('trata datas inválidas como "-"', () => {
    const fixture = criarComTemplate(entrega({ data_inicio: 'inválida', data_fim: null }));
    fixture.detectChanges();

    expect(fixture.componentInstance.periodo()).toBe('- a -');
  });
});
