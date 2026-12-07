import { ComponentFixture, TestBed } from '@angular/core/testing';

import { AvatarIniciaisComponent } from './avatar-iniciais.component';

/**
 * Testes do AvatarIniciaisComponent — avatar circular com as iniciais do nome.
 */
describe('AvatarIniciaisComponent', () => {
  let fixture: ComponentFixture<AvatarIniciaisComponent>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AvatarIniciaisComponent],
    }).compileComponents();

    fixture = TestBed.createComponent(AvatarIniciaisComponent);
  });

  function render(nome: string, titulo?: string): HTMLElement {
    fixture.componentRef.setInput('nome', nome);
    if (titulo !== undefined) {
      fixture.componentRef.setInput('titulo', titulo);
    }
    fixture.detectChanges();
    return fixture.nativeElement.querySelector('.avatar-iniciais') as HTMLElement;
  }

  it('exibe as iniciais do nome', () => {
    const avatar = render('João da Silva');
    expect(avatar.textContent?.trim()).toBe('JS');
  });

  it('usa o nome como title quando titulo não é informado', () => {
    const avatar = render('Maria');
    expect(avatar.getAttribute('title')).toBe('Maria');
  });

  it('usa o titulo customizado quando informado', () => {
    const avatar = render('Maria', 'Maria — PT #42');
    expect(avatar.getAttribute('title')).toBe('Maria — PT #42');
  });
});
