<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Run 15 was created by the removed hard-coded frontend demo runner.
        DB::table('test_runs')
            ->where('id', 15)
            ->where('title', 'Run 15')
            ->delete();
    }

    public function down(): void
    {
        // Legacy demo data is intentionally not restored.
    }
};
