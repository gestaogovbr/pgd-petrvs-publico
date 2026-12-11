<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE planos_entregas_entregas MODIFY homologado TINYINT NOT NULL DEFAULT 0 COMMENT 'Se a entrega foi ou não homologada'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE planos_entregas_entregas MODIFY homologado TINYINT NOT NULL COMMENT 'Se a entrega foi ou não homologada'");
    }
};
