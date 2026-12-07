<?php

use App\Support\DatabaseCapabilities;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
