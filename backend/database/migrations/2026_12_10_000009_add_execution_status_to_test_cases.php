<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->string('code_file')->nullable()->after('status');
            $table->timestampTz('code_generated_at')->nullable()->after('code_file');
            $table->string('last_run_status')->nullable()->after('code_generated_at');
            $table->unsignedBigInteger('last_run_id')->nullable()->after('last_run_status');
            $table->timestampTz('last_run_at')->nullable()->after('last_run_id');
        });
    }

    public function down(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropColumn(['code_file', 'code_generated_at', 'last_run_status', 'last_run_id', 'last_run_at']);
        });
    }
};
