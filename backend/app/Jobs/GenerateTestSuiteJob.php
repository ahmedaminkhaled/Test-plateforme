<?php

namespace App\Jobs;

use App\Models\AiGenerationJob;
use App\Services\TestSuiteGenerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class GenerateTestSuiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;
    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public string $storyId,
        public array $techniques,
        public ?string $model,
    ) {}

    public function handle(TestSuiteGenerationService $generator): void
    {
        $job = AiGenerationJob::findOrFail($this->jobId);
        $job->update(['status' => 'running']);

        try {
            $result = $generator->generate(
                \App\Models\UserStory::findOrFail($this->storyId),
                $this->techniques,
                $this->model,
            );
            $job->update(['status' => 'completed', 'result' => $result]);
        } catch (\Throwable $exception) {
            $job->update(['status' => 'failed', 'error' => $exception->getMessage()]);
            throw $exception;
        } finally {
            Cache::lock('ai-generation:user-story:' . $this->storyId)->forceRelease();
        }
    }
}
