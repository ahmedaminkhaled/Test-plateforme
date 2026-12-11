<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $stories = DB::table('user_stories')->where('is_generated', true)->get();

        foreach ($stories as $story) {
            $hasSuite = DB::table('test_suites')->where('user_story_id', $story->id)->exists();
            $caseCount = DB::table('test_cases')->where('user_story_id', $story->id)->whereNull('suite_id')->count();
            if ($hasSuite || $caseCount === 0) continue;

            $suiteId = 'SUITE-' . strtoupper($story->id) . '-LEGACY';
            DB::table('test_suites')->insert([
                'id' => $suiteId,
                'user_story_id' => $story->id,
                'title' => 'Test suite: ' . $story->title,
                'objective' => 'Migrated suite created from previously generated test cases.',
                'status' => 'needs_review',
                'case_count' => $caseCount,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('test_cases')->where('user_story_id', $story->id)->whereNull('suite_id')->update(['suite_id' => $suiteId]);
        }
    }

    public function down(): void
    {
        DB::table('test_cases')->where('suite_id', 'like', '%-LEGACY')->update(['suite_id' => null]);
        DB::table('test_suites')->where('id', 'like', '%-LEGACY')->delete();
    }
};
