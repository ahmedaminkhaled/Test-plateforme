<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Remove only the two known demo rows created by the deleted TestRunSeeder.
        DB::table('test_runs')
            ->whereIn('id', [13, 14])
            ->whereIn('title', ['Run 13', 'Run 14'])
            ->delete();
    }

    public function down(): void
    {
        // Demo data is intentionally not restored.
    }
};
