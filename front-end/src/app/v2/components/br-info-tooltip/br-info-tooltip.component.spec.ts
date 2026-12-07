import { ComponentFixture, TestBed } from '@angular/core/testing';
import { CUSTOM_ELEMENTS_SCHEMA, ChangeDetectorRef } from '@angular/core';

import { BrInfoTooltipComponent } from './br-info-tooltip.component';

/**
 * Contrato do wrapper: texto no slot `content`, densidade repassada ao
 * `br-tooltip`, gatilho com ícone de informação e rótulo acessível derivado do
 * texto. `CUSTOM_ELEMENTS_SCHEMA` permite inspecionar a estrutura sem registrar
 * os custom elements do DS.
 */
describe('BrInfoTooltipComponent', () => {
  let component: BrInfoTooltipComponent;
  let fixture: ComponentFixture<BrInfoTooltipComponent>;
  let host: HTMLElement;

  /** Re-renderiza respeitando o OnPush do componente após mudar um input. */
  function renderizar(): void {
    fixture.componentRef.injector.get(ChangeDetectorRef).markForCheck();
    fixture.detectChanges();
    host = fixture.nativeElement as HTMLElement;
  }

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [BrInfoTooltipComponent],
      schemas: [CUSTOM_ELEMENTS_SCHEMA],
    }).compileComponents();

    fixture = TestBed.createComponent(BrInfoTooltipComponent);
    component = fixture.componentInstance;
    component.texto = 'Texto informativo de teste';
    renderizar();
  });

  it('cria o componente', () => {
    expect(component).toBeTruthy();
  });

  it('projeta o texto no slot="content" dentro de .tooltip-conteudo', () => {
    const conteudo = host.querySelector('.tooltip-conteudo');
    expect(conteudo).withContext('.tooltip-conteudo ausente').toBeTruthy();
    expect(conteudo?.getAttribute('slot')).toBe('content');
    expect(conteudo?.textContent?.trim()).toBe('Texto informativo de teste');
  });

  it('renderiza o gatilho br-icon no slot="trigger" com o ícone de informação', () => {
    const gatilho = host.querySelector('br-icon[slot="trigger"]');
    expect(gatilho).withContext('gatilho br-icon[slot="trigger"] ausente').toBeTruthy();
    const icone = gatilho?.querySelector('i');
    expect(icone?.classList.contains('fa-info-circle')).toBeTrue();
    expect(icone?.classList.contains('fas')).toBeTrue();
  });

  // `BrTooltip` é componente Angular, não custom element: `[density]`/`[position]`
  // chegam como propriedades do elemento, não atributos. Os asserts leem a prop.

  it('usa density="small" por padrão no br-tooltip', () => {
    const tooltip = host.querySelector('br-tooltip');
    expect(tooltip).withContext('br-tooltip ausente').toBeTruthy();
    expect((tooltip as unknown as { density: string }).density).toBe('small');
  });

  it('repassa density customizada ao br-tooltip', () => {
    component.density = 'medium';
    renderizar();
    expect((host.querySelector('br-tooltip') as unknown as { density: string }).density).toBe('medium');
  });

  it('repassa position ao br-tooltip quando informada', () => {
    component.position = 'bottom';
    renderizar();
    expect((host.querySelector('br-tooltip') as unknown as { position: string }).position).toBe('bottom');
  });

  it('mantém position default (top) quando não informada', () => {
    expect((host.querySelector('br-tooltip') as unknown as { position: string }).position).toBe('top');
  });

  it('deriva o rótulo acessível do próprio texto e o aplica ao gatilho', () => {
    expect(component.rotuloAcessivel).toBe('Texto informativo de teste');
    const gatilho = host.querySelector('br-icon[slot="trigger"]');
    expect(gatilho?.getAttribute('aria-label')).toBe('Texto informativo de teste');
  });

  it('respeita ariaLabel explícito quando informado', () => {
    component.ariaLabel = 'Informação sobre a coluna Participantes';
    renderizar();
    expect(component.rotuloAcessivel).toBe('Informação sobre a coluna Participantes');
    expect(host.querySelector('br-icon[slot="trigger"]')?.getAttribute('aria-label')).toBe(
      'Informação sobre a coluna Participantes'
    );
  });

  it('respeita iconeClasse customizada', () => {
    component.iconeClasse = 'fas fa-circle-info';
    renderizar();
    const icone = host.querySelector('br-icon[slot="trigger"] i');
    expect(icone?.classList.contains('fa-circle-info')).toBeTrue();
    expect(icone?.classList.contains('fa-info-circle')).toBeFalse();
  });

  it('atualiza o texto projetado quando o input muda', () => {
    component.texto = 'Outro texto';
    renderizar();
    expect(host.querySelector('.tooltip-conteudo')?.textContent?.trim()).toBe('Outro texto');
  });
});
