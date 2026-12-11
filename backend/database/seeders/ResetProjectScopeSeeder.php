<?php

namespace Database\Seeders;

use App\Models\AiGenerationJob;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\UserStory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Deliberately clears project data before a new target and scope are configured. */
class ResetProjectScopeSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            AiGenerationJob::query()->delete();
            TestCase::query()->delete();
            TestSuite::query()->delete();
            TestRun::query()->delete();
            UserStory::query()->delete();

            $this->call(UserStorySeeder::class);

        });
    }
}
