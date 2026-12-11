<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_suites', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_story_id');
            $table->string('title');
            $table->text('objective');
            $table->string('status')->default('needs_review');
            $table->unsignedInteger('case_count')->default(0);
            $table->timestamps();

            $table->foreign('user_story_id')
                ->references('id')->on('user_stories')->onDelete('cascade');
            $table->index('user_story_id');
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->string('suite_id')->nullable()->after('user_story_id');
            $table->foreign('suite_id')->references('id')->on('test_suites')->nullOnDelete();
            $table->index('suite_id');
        });
    }

    public function down(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropForeign(['suite_id']);
            $table->dropIndex(['suite_id']);
            $table->dropColumn('suite_id');
        });
        Schema::dropIfExists('test_suites');
    }
};
