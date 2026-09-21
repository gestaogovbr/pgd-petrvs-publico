<?php

use App\Support\DatabaseCapabilities;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TODO(release): esta migration usa o prefixo 9999_12_31_* PROPOSITALMENTE para
 * rodar SEMPRE por último (apos as migrations versionX_Y_Z existentes), evitando
 * conflito de ordenacao enquanto a migration de release do PE nao existe. Na release,
 * renomear para a data correta (entre a versionX_Y_(N-1) e a versionX_Y_N do bump do PE)
 * e remover o sufixo _TODO_reordenar_release do nome do arquivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DatabaseCapabilities::suportaFullText()) {
            return;
        }

        Schema::table("planos_entregas", function (Blueprint $table) {
            $table->fullText("nome", "ft_planos_entregas_nome");
        });
    }

    public function down(): void
    {
        if (!DatabaseCapabilities::suportaFullText()) {
            return;
        }

        Schema::table("planos_entregas", function (Blueprint $table) {
            $table->dropFullText("ft_planos_entregas_nome");
        });
    }
};
