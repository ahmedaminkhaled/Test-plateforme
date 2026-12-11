<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserStory;
use App\Http\Requests\StoreUserStoryRequest;
use App\Http\Requests\UpdateUserStoryRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use App\Services\TestCaseSchemaValidator;
use App\Models\AiGenerationJob;
use App\Jobs\GenerateTestSuiteJob;
use Illuminate\Support\Str;

class UserStoryController extends Controller
{
    public function index(): JsonResponse
    {
        $stories = UserStory::withCount(['testCases', 'testSuites'])->get();
        return response()->json($stories);
    }

    public function show(string $id): JsonResponse
    {
        $story = UserStory::with('testCases')->findOrFail($id);
        return response()->json($story);
    }

    public function store(StoreUserStoryRequest $request): JsonResponse
    {
        $story = UserStory::create($request->validated());
        return response()->json($story, 201);
    }

    public function update(UpdateUserStoryRequest $request, string $id): JsonResponse
    {
        $story = UserStory::findOrFail($id);
        $story->update($request->validated());
        return response()->json($story);
    }

    public function destroy(string $id): JsonResponse
    {
        $story = UserStory::findOrFail($id);
        $story->delete();
        return response()->json(null, 204);
    }

    public function generateSuite(string $id, TestCaseSchemaValidator $validator): JsonResponse
    {
        $story = UserStory::findOrFail($id);
        // Clean up the legacy empty suite created by older failed generations.
        $story->testSuites()->where('case_count', 0)->delete();
        $existingSuite = $story->testSuites()->where('case_count', '>', 0)->latest()->first();
        if ($existingSuite) {
            return response()->json([
                'message' => 'A test suite already exists for this user story.',
                'suite' => $existingSuite->load('testCases'),
            ], 409);
        }
        $lock = Cache::lock('ai-generation:user-story:' . $story->id, 900);

        if (! $lock->get()) {
            return response()->json([
                'message' => 'Generation is already running for this user story. Please wait for it to finish.',
            ], 429, ['Retry-After' => '5']);
        }

        $job = AiGenerationJob::create([
            'id' => (string) Str::uuid(),
            'user_story_id' => $story->id,
            'status' => 'queued',
        ]);

        GenerateTestSuiteJob::dispatch(
            $job->id,
            $story->id,
            request()->input('techniques', []),
            request()->input('model'),
        );

        return response()->json([
            'job_id' => $job->id,
            'status' => 'queued',
            'message' => 'Test-suite generation queued.',
        ], 202);
    }

    public function generateTestCases(string $id, TestCaseSchemaValidator $validator): JsonResponse
    {
        return $this->generateSuite($id, $validator);
    }

    public function generationStatus(string $jobId): JsonResponse
    {
        $job = AiGenerationJob::findOrFail($jobId);
        if (
            in_array($job->status, ['queued', 'running'], true)
            && $job->updated_at?->lt(now()->subMinutes(16))
        ) {
            $job->update([
                'status' => 'failed',
                'error' => 'Generation timed out after 16 minutes. No suite was saved; generate again.',
            ]);
            Cache::lock('ai-generation:user-story:' . $job->user_story_id)->forceRelease();
            $job->refresh();
        }
        return response()->json([
            'job_id' => $job->id,
            'status' => $job->status,
            'result' => $job->result,
            'error' => $job->error,
        ]);
    }
}
