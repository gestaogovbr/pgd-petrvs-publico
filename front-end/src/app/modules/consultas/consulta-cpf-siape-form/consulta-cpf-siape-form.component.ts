import { signal, Component, Injector, ViewChild, ViewRef } from '@angular/core';
import { AbstractControl, FormGroup } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { acompanharEsperaSiape, MENSAGEM_ESPERA_SIAPE, MENSAGEM_FALHA_SIAPE } from '../consulta-cpf-siape-feedback';
import { EditableFormComponent } from 'src/app/components/editable-form/editable-form.component';
import { UsuarioDaoService } from 'src/app/dao/usuario-dao.service';
import { IIndexable } from 'src/app/models/base.model';
import { Usuario } from 'src/app/models/usuario.model';
import { NavigateResult } from 'src/app/services/navigate.service';
import { PageFormBase } from '../../base/page-form-base';
import { UnidadeIntegranteDaoService } from 'src/app/dao/unidade-integrante-dao.service';
import { IntegranteConsolidado } from 'src/app/models/unidade-integrante.model';

@Component({
    selector: 'consulta-cpf-siape-form',
    templateUrl: './consulta-cpf-siape-form.component.html',
    styleUrls: ['./consulta-cpf-siape-form.component.scss'],
    standalone: false
})
export class ConsultaCpfSiapeFormComponent extends PageFormBase<Usuario, UsuarioDaoService> {
  @ViewChild(EditableFormComponent, { static: false }) public editableForm?: EditableFormComponent
  readonly aguardandoSiape = signal(false);
  readonly mensagemEsperaSiape = MENSAGEM_ESPERA_SIAPE;
  public usuarios: Usuario[] = [];
  public integranteDao: UnidadeIntegranteDaoService;
  
  public form: FormGroup;
  public erros: string = '';
  public dadosPessoais: any;
  public dadosFuncionais: any;
  public integrantes: IntegranteConsolidado[] = [];

  constructor(public injector: Injector) {
    super(injector, Usuario, UsuarioDaoService);
    this.integranteDao = injector.get<UnidadeIntegranteDaoService>(UnidadeIntegranteDaoService);
    this.form = this.fh.FormBuilder({
      cpf: {default: ""},
    }, this.cdRef, this.validate);
  }

  public loadData(entity: Usuario, form: FormGroup): void | Promise<void> {
    //throw new Error('Method not implemented.');
  }

  public initializeData(form: FormGroup): void | Promise<void> {
    //throw new Error('Method not implemented.');
  }

  public saveData(form: IIndexable): Promise<boolean | Usuario | NavigateResult | null | undefined> {
    throw new Error('Method not implemented.');
  }

  public validate = (control: AbstractControl, controlName: string) => {
    let result = null;
    if(['cpf'].indexOf(controlName) >= 0 && !control.value?.length) {
      result = "Obrigatório";
    };
    return result;
  }

  public async onClickCPF() {
    if (this.form.valid && !this.loading) {
      this.loading = true;
      this.clearErros();
      try {
        const cpf = this.form.get('cpf')?.value.replace(/\D/g, '');
        this.usuarios = (await this.dao?.query({ where: [['cpf', '==', cpf]] })
          .asPromise()) ?? [];

        this.integrantes = [];

        const integrantesPorUsuario = await Promise.all(
          this.usuarios.map(usuario => this.integranteDao.carregarIntegrantes("", usuario.id))
        );
        this.integrantes = integrantesPorUsuario.flatMap(resultado =>
          resultado.integrantes.filter(integrante => integrante.atribuicoes?.length > 0)
        );

        const result = await firstValueFrom(this.dao!.consultarSIAPE(cpf).pipe(
          acompanharEsperaSiape(visivel => this.aguardandoSiape.set(visivel))
        ));
        const status = Number(result?.status);
        const hasResponseStatus = Number.isInteger(status);
        const isSuccessStatus = !hasResponseStatus || [200, 201].includes(status);

        if (isSuccessStatus && result?.success) {
          this.dadosPessoais = result.pessoais;
          this.dadosFuncionais = result.funcionais;

          this.go.navigate(
            {
              route: ['consultas', 'cpf-siape-result']
            },
            {
              metadata: {
                cpf: this.form.get('cpf')?.value,
                usuario: this.usuarios,
                dadosPessoais: result.pessoais,
                dadosFuncionais: result.funcionais,
                integrantes: this.integrantes
              }
            }
          );
          return;
        }

        this.error("Erro ao consultar CPF no SIAPE: " + this.getSiapeErrorMessage(result));
      } catch (error: any) {
        this.error("Erro ao consultar CPF no SIAPE: " + this.getSiapeErrorMessage(error));
      } finally {
        this.loading = false;
        this.detectChangesIfActive();
      }
    }
  }

  private detectChangesIfActive(): void {
    const viewRef = this.cdRef as ViewRef;

    if (!viewRef.destroyed) {
      this.cdRef.detectChanges();
    }
  }

  private getSiapeErrorMessage(error: any): string {
    const message = error?.error?.error
      || error?.error?.message
      || error?.message
      || error?.error
      || error;

    if (typeof message === 'string' && message.trim().length) {
      return message;
    }

    const status = error?.status;
    if (typeof status === 'number' && status > 0) {
      return `Falha na consulta (status ${status}).`;
    }

    return MENSAGEM_FALHA_SIAPE;
  }

  ngOnInit() {
    super.ngOnInit();
  }

}
