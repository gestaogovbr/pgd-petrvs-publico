<?php

use App\Traits\Version;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    use Version;

    public function up(): void
    {
        $this->version("3.3.5");
    }

    public function down(): void
    {
        $this->version("3.3.4");
    }
};
