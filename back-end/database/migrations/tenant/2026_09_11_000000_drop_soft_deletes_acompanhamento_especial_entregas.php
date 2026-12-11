<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acompanhamento_especial_entregas')) {
            return;
        }

        if (Schema::hasColumn('acompanhamento_especial_entregas', 'deleted_at')) {
            Schema::table('acompanhamento_especial_entregas', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('acompanhamento_especial_entregas')) {
            return;
        }

        if (! Schema::hasColumn('acompanhamento_especial_entregas', 'deleted_at')) {
            Schema::table('acompanhamento_especial_entregas', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }
};
