<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Services\TestCaseSchemaValidator;
use App\Http\Requests\StoreTestCaseRequest;
use App\Http\Requests\UpdateTestCaseRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class TestCaseController extends Controller
{
    protected TestCaseSchemaValidator $validatorService;

    public function __construct(TestCaseSchemaValidator $validatorService)
    {
        $this->validatorService = $validatorService;
    }

    public function index(Request $request): JsonResponse
    {
        $query = TestCaseModel::with('suite');
        if ($request->has('user_story_id')) {
            $query->where('user_story_id', $request->query('user_story_id'));
        }
        if ($request->has('type')) {
            $query->where('type', $request->query('type'));
        }
        if ($request->has('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->has('search')) {
            $search = $request->query('search');
            $query->where(function($q) use ($search) {
                $q->where('title', 'ilike', "%$search%")
                  ->orWhere('objective', 'ilike', "%$search%");
            });
        }
        $cases = $query->get();
        return response()->json($cases);
    }

    public function show(string $id): JsonResponse
    {
        $case = TestCaseModel::with('suite')->findOrFail($id);
        return response()->json($case);
    }

    public function store(StoreTestCaseRequest $request): JsonResponse
    {
        $data = $request->validated();
        
        // Validate against canonical JSON schema
        $errors = $this->validatorService->validate($data);
        if (!empty($errors)) {
            return response()->json(['errors' => $errors], 422);
        }

        $case = TestCaseModel::create($data);
        return response()->json($case, 201);
    }

    public function update(UpdateTestCaseRequest $request, string $id): JsonResponse
    {
        $case = TestCaseModel::findOrFail($id);
        $merged = array_merge($case->toArray(), $request->validated());

        // Validate updated state against canonical JSON schema
        $errors = $this->validatorService->validate($merged);
        if (!empty($errors)) {
            return response()->json(['errors' => $errors], 422);
        }

        $case->update($request->validated());
        return response()->json($case);
    }

    public function destroy(string $id): JsonResponse
    {
        $case = TestCaseModel::findOrFail($id);
        $case->delete();
        return response()->json(null, 204);
    }

    /** Replace a rejected AI-generated case while preserving its suite and id. */
    public function regenerate(string $id): JsonResponse
    {
        $case = TestCaseModel::findOrFail($id);
        if ($case->status !== 'rejected') {
            return response()->json([
                'message' => 'Only a rejected test case can be regenerated.',
            ], 409);
        }

        $story = $case->userStory;
        if (! $story) {
            return response()->json(['message' => 'The test case has no user story.'], 422);
        }

        try {
            $response = Http::timeout(config('services.ai.timeout', 300))
                ->post(rtrim(config('services.ai.url'), '/') . '/generate-test-cases', [
                    'id' => $story->id,
                    'title' => $story->title,
                    'story_text' => $story->story_text,
                    'acceptance_criteria' => $story->acceptance_criteria ?? [],
                    'business_rules' => $story->business_rules ?? [],
                    'techniques' => [$case->design_technique],
                    'model' => request()->input('model'),
                    'case_count' => 1,
                    'replacement_context' => 'Replace this rejected case with one precise, executable black-box case for the same story and criterion. Do not repeat its defects: ' . json_encode([
                        'title' => $case->title,
                        'objective' => $case->objective,
                        'preconditions' => $case->preconditions,
                        'steps' => $case->steps,
                        'expected_result' => $case->expected_result,
                    ]),
                ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => 'AI service is unavailable.',
                'detail' => $exception->getMessage(),
            ], 502);
        }

        if ($response->failed()) {
            return response()->json([
                'message' => 'Test-case regeneration failed.',
                'detail' => $response->json('detail', $response->body()),
            ], in_array($response->status(), [422, 429, 503], true) ? $response->status() : 502);
        }

        $generated = $response->json('test_cases.0');
        if (! is_array($generated)) {
            return response()->json(['message' => 'AI returned no replacement test case.'], 422);
        }

        $replacement = [
            'id' => $case->id,
            'user_story_id' => $story->id,
            'user_story_title' => $story->title,
            'title' => $generated['title'] ?? $generated['objective'] ?? $case->title,
            'objective' => $generated['objective'] ?? '',
            'preconditions' => $generated['preconditions'] ?? [],
            'test_data' => $generated['test_data'] ?? [],
            'steps' => $generated['steps'] ?? [],
            'expected_result' => $generated['expected_result'] ?? '',
            'type' => $generated['type'] ?? $case->type,
            'design_technique' => $generated['design_technique'] ?? $case->design_technique,
            'acceptance_criterion_covered' => $generated['acceptance_criterion_covered'] ?? $case->acceptance_criterion_covered,
            'status' => 'needs_review',
        ];
        $errors = $this->validatorService->validate($replacement);
        if ($errors) {
            return response()->json(['message' => 'AI returned an invalid replacement test case.', 'errors' => $errors], 422);
        }

        $case->update($replacement);
        return response()->json($case->fresh());
    }

    public function generateCode(string $id): JsonResponse
    {
        $case = TestCaseModel::findOrFail($id);

        try {
            $payload = $case->toCanonicalArray();
            $payload['model'] = request()->input('model');
            $response = Http::timeout(config('services.ai.timeout', 300))
                ->post(rtrim(config('services.ai.url'), '/') . '/generate-code', $payload);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => 'AI service is unavailable.',
                'detail' => $exception->getMessage(),
            ], 502);
        }

        if ($response->failed()) {
            $detail = $response->json('detail', $response->body());
            return response()->json([
                'message' => 'AI code generation failed.',
                'detail' => $detail,
            ], in_array($response->status(), [422, 429, 503], true) ? $response->status() : 502);
        }

        $result = $response->json();
        $case->update([
            'code_file' => $result['file'] ?? null,
            'code_generated_at' => now(),
        ]);

        return response()->json(array_merge($result, ['test_case' => $case->fresh()]));
    }

    public function run(string $id): JsonResponse
    {
        $case = TestCaseModel::with('suite')->findOrFail($id);
        $executionTimeout = config('services.ai.test_execution_timeout', 75);

        try {
            $payload = [
                'test_case' => $case->toCanonicalArray(),
                'base_url' => env('BASE_URL', 'http://localhost:8080'),
                'model' => request()->input('model'),
                'timeout' => $executionTimeout,
            ];
            $response = Http::timeout($executionTimeout + 15)
                ->post(rtrim(config('services.ai.url'), '/') . '/run-test', $payload);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => 'AI test runner is unavailable.',
                'detail' => $exception->getMessage(),
            ], 502);
        }

        if ($response->failed()) {
            return response()->json([
                'message' => 'Test execution failed to start.',
                'detail' => $response->json('detail', $response->body()),
            ], $response->status() >= 400 && $response->status() < 500 ? $response->status() : 502);
        }

        $result = $response->json();
        $status = $result['status'] ?? 'failed';
        $passed = $status === 'passed' ? 1 : 0;
        $run = TestRun::create([
            'title' => 'Test run: ' . $case->title,
            'timestamp_label' => now()->toIso8601String(),
            'browsers' => ['Chrome (Selenium)'],
            'total_tests' => 1,
            'passed_tests' => $passed,
            'failed_tests' => $passed ? 0 : 1,
            'skipped_tests' => 0,
            'suites' => [[
                'name' => $case->suite?->title ?? 'Single test execution',
                'passed' => $passed,
                'total' => 1,
                'percentage' => $passed ? 100 : 0,
            ]],
            'anomalies' => $passed ? [] : [[
                'testId' => $case->id,
                'testTitle' => $case->title,
                'description' => str($result['output'] ?? 'Test execution failed.')->squish()->limit(400),
                'suite' => $case->suite?->title ?? 'Single test execution',
                'badgeText' => ucfirst($status),
                'badgeType' => 'bad',
                'browser' => 'Chrome',
            ]],
        ]);

        $case->update([
            'last_run_status' => $status,
            'last_run_id' => $run->id,
            'last_run_at' => now(),
        ]);

        return response()->json(array_merge($result, ['run_id' => $run->id, 'test_case' => $case->fresh()]));
    }
}
