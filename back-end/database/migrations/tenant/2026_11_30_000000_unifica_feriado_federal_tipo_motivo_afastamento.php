<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O seeder passou a usar "Feriado municipal/distrital/estadual/federal" no lugar de
 * "Feriado municipal/distrital/estadual". Como o seeder usa firstOrCreate por nome,
 * os tenants já semeados ficaram com os dois registros. Mantém apenas o novo,
 * repontando as ocorrências (afastamentos) do registro antigo.
 */
return new class extends Migration
{
    private const NOME_ANTIGO = 'Feriado municipal/distrital/estadual';
    private const NOME_NOVO = 'Feriado municipal/distrital/estadual/federal';

    public function up(): void
    {
        $tipoAntigo = DB::table('tipos_motivos_afastamentos')
            ->where('nome', self::NOME_ANTIGO)
            ->first();

        if ($tipoAntigo === null) {
            return;
        }

        $tipoNovo = DB::table('tipos_motivos_afastamentos')
            ->where('nome', self::NOME_NOVO)
            ->first();

        DB::transaction(function () use ($tipoAntigo, $tipoNovo) {
            if ($tipoNovo !== null) {
                DB::table('afastamentos')
                    ->where('tipo_motivo_afastamento_id', $tipoAntigo->id)
                    ->update(['tipo_motivo_afastamento_id' => $tipoNovo->id]);

                DB::table('tipos_motivos_afastamentos')
                    ->where('id', $tipoAntigo->id)
                    ->delete();
            } else {
                DB::table('tipos_motivos_afastamentos')
                    ->where('id', $tipoAntigo->id)
                    ->update(['nome' => self::NOME_NOVO]);
            }
        });
    }

    public function down(): void
    {
        // Irreversível - dados já migrados
    }
};
