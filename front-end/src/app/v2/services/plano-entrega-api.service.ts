import {Injectable, inject} from "@angular/core";
import {HttpClient} from "@angular/common/http";
import {Observable, map} from "rxjs";
import {GlobalsService} from "src/app/services/globals.service";

/** Linha da tabela de Entregas do Plano (contrato v2 #2461, EntregaLinhaResumoDTO). */
export interface PlanoEntregaEntregaItem {
	id: string;
	/** Título curto da entrega (coluna `descricao`; "Nome da Entrega" no cadastro). */
	nome: string;
	/** Descrição longa da entrega (coluna `descricao_entrega`). */
	descricao: string | null;
	data_inicio: string;
	data_fim: string | null;
	tipo_meta: string;
	meta_valor: number;
	progresso_inicio: number;
	valor_atingido: number;
	esforco_planejado: number;
	esforco_realizado: number;
	repeticao_ativa: boolean;
	vinculo_planejamento: boolean;
	vinculo_cadeia_valor: boolean;
	vinculo_entrega_superior: boolean;
	vinculo_entrega_subordinada: boolean;
	ponto_focal_nome: string | null;
	situacao: string;
	situacao_label: string;
	situacao_complementar: string | null;
	participantes: { nome: string }[];
	etiquetas: unknown[];
	/** Início do próximo ciclo de repetição (Y-m-d) ou null. */
	proxima_repeticao: string | null;
	/** Hoje já no último ciclo de repetição. */
	ultima_repeticao: boolean;
}

export interface PlanoEntregaItem {
	id: string;
	nome: string;
	numero: number;
	status: string;
	data_inicio: string;
	data_fim: string | null;
}

@Injectable()
export class PlanoEntregaApiService {
	private readonly http = inject(HttpClient);
	private readonly gb = inject(GlobalsService);
	private readonly base = "/api/v2/plano-entrega";

	buscarPorUnidade(unidadeId: string, data_inicio: Date | null, data_fim: Date | null): Observable<PlanoEntregaItem[]> {
		const params: Record<string, string> = {unidade_id: unidadeId};
		if (data_inicio) params['data_inicio'] = this.toIsoDate(data_inicio);
		if (data_fim) params['data_fim'] = this.toIsoDate(data_fim);
		return this.http
			.get<{
				success: boolean;
				data: PlanoEntregaItem[];
			}>(`${this.gb.servidorURL}${this.base}`, {params})
			.pipe(
				map((response) => (Array.isArray(response?.data) ? response.data : [])),
			);
	}

	private toIsoDate(date: Date): string {
		const d = date instanceof Date ? date : new Date(date);
		return d.toISOString().split('T')[0];
	}

	queryEntregasPorPlano(planoEntregaId: string): Observable<PlanoEntregaEntregaItem[]> {
		return this.http
			.get<{
				success: boolean;
				data: PlanoEntregaEntregaItem[];
			}>(`${this.gb.servidorURL}${this.base}/${planoEntregaId}/entrega`)
			.pipe(map((res) => (Array.isArray(res?.data) ? res.data : [])));
	}
}
