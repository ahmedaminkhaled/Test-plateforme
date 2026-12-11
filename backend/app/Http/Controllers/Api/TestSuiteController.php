<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TestSuite;
use App\Models\TestRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class TestSuiteController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(TestSuite::with(['userStory', 'testCases'])->latest()->get());
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(TestSuite::with(['userStory', 'testCases'])->findOrFail($id));
    }

    public function run(string $id): JsonResponse
    {
        $suite = TestSuite::with('testCases')->findOrFail($id);
        $executionTimeout = config('services.ai.test_execution_timeout', 75);

        try {
            $response = Http::timeout(($executionTimeout + 15) * max(1, $suite->testCases->count()))
                ->post(rtrim(config('services.ai.url'), '/') . '/run-suite', [
                    'suite' => $suite->toArray(),
                    'base_url' => env('BASE_URL', 'http://localhost:8080'),
                    'model' => request()->input('model'),
                    'timeout' => $executionTimeout,
                ]);
        } catch (\Throwable $exception) {
            return response()->json(['message' => 'AI test runner is unavailable.', 'detail' => $exception->getMessage()], 502);
        }

        if ($response->failed()) {
            return response()->json(['message' => 'Suite execution failed to start.', 'detail' => $response->body()], 502);
        }

        $result = $response->json();
        $casesById = $suite->testCases->keyBy('id');
        $run = TestRun::create([
            'title' => 'Suite run: ' . $suite->title,
            'timestamp_label' => now()->toIso8601String(),
            'browsers' => ['Chrome (Selenium)'],
            'total_tests' => $result['count'] ?? 0,
            'passed_tests' => $result['passed'] ?? 0,
            'failed_tests' => $result['failed'] ?? 0,
            'skipped_tests' => 0,
            'suites' => [[
                'name' => $suite->title,
                'passed' => $result['passed'] ?? 0,
                'total' => $result['count'] ?? 0,
                'percentage' => ($result['count'] ?? 0) > 0
                    ? round((($result['passed'] ?? 0) / $result['count']) * 100)
                    : 0,
            ]],
            'anomalies' => collect($result['results'] ?? [])
                ->filter(fn ($item) => ($item['status'] ?? '') !== 'passed')
                ->map(fn ($item) => [
                    'testId' => $item['id'] ?? 'unknown',
                    'testTitle' => $casesById->get($item['id'] ?? null)?->title ?? $item['id'] ?? 'Failed test',
                    'description' => str($item['output'] ?? 'Test failed.')->squish()->limit(400),
                    'suite' => $suite->title,
                    'badgeText' => ucfirst($item['status'] ?? 'failed'),
                    'badgeType' => 'bad',
                    'browser' => 'Chrome',
                ])->values()->all(),
        ]);

        $resultByCaseId = collect($result['results'] ?? [])->keyBy('id');
        foreach ($suite->testCases as $testCase) {
            $caseResult = $resultByCaseId->get($testCase->id);
            if (! $caseResult) {
                continue;
            }
            $testCase->update([
                'last_run_status' => $caseResult['status'] ?? 'failed',
                'last_run_id' => $run->id,
                'last_run_at' => now(),
            ]);
        }

        return response()->json(array_merge($result, ['run_id' => $run->id]));
    }
}
