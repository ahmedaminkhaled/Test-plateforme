<?php

namespace App\Services;

use App\Models\TestSuite;
use App\Models\TestCase as TestCaseModel;
use App\Models\UserStory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class TestSuiteGenerationService
{
    private const MINIMUM_CASES_PER_SUITE = 7;

    public function generate(UserStory $story, array $techniques, ?string $model): array
    {
        $requestedCaseCount = self::MINIMUM_CASES_PER_SUITE;
        $response = Http::timeout(config('services.ai.timeout', 300))
            ->post(rtrim(config('services.ai.url'), '/') . '/generate-test-cases', [
                'id' => $story->id,
                'title' => $story->title,
                'story_text' => $story->story_text,
                'acceptance_criteria' => $story->acceptance_criteria ?? [],
                'business_rules' => $story->business_rules ?? [],
                'techniques' => $techniques,
                'model' => $model,
                // A suite needs enough cases to cover positive, negative and
                // boundary/state scenarios; technique count is not a coverage cap.
                'case_count' => $requestedCaseCount,
            ]);

        if ($response->failed()) {
            throw new \RuntimeException('AI service failed: ' . $response->body());
        }

        $generatedCases = $response->json('test_cases');
        if (! is_array($generatedCases) || $generatedCases === []) {
            throw new \RuntimeException('AI returned no valid test cases. No suite was saved; generate again.');
        }

        $validator = app(TestCaseSchemaValidator::class);
        $valid = [];

        $created = [];
        $rejected = [];
        foreach ($generatedCases as $index => $generated) {
            if (! is_array($generated)) {
                $rejected[] = ['id' => 'unknown', 'errors' => ['Generated item is not a test-case object.']];
                continue;
            }
            $data = [
                'id' => $this->uniqueTestCaseId($generated['id'] ?? null, $story->id, $index),
                'user_story_id' => $story->id,
                'user_story_title' => $story->title,
                'title' => $generated['title'] ?? ($generated['objective'] ?? 'Generated test case'),
                'objective' => $generated['objective'] ?? '',
                'preconditions' => $generated['preconditions'] ?? [],
                'test_data' => $generated['test_data'] ?? [],
                'steps' => $generated['steps'] ?? [],
                'expected_result' => $generated['expected_result'] ?? '',
                'type' => $generated['type'] ?? 'positive',
                'design_technique' => $generated['design_technique'] ?? 'Equivalence partitioning',
                'acceptance_criterion_covered' => $generated['acceptance_criterion_covered'] ?? 'Generated from the user story',
                'status' => 'needs_review',
            ];

            $errors = $validator->validate($data);
            if ($errors) {
                $rejected[] = ['id' => $data['id'], 'errors' => $errors];
                continue;
            }
            $valid[] = $data;
        }

        if ($valid === []) {
            throw new \RuntimeException('AI returned no schema-valid test cases. No suite was saved; generate again.');
        }
        if (count($valid) < $requestedCaseCount) {
            throw new \RuntimeException(
                "AI returned only " . count($valid) . " schema-valid test cases; a suite requires at least {$requestedCaseCount}. No suite was saved."
            );
        }

        return DB::transaction(function () use ($story, $valid, $rejected): array {
            $suite = TestSuite::create([
                'id' => $this->uniqueSuiteId($story->id),
                'user_story_id' => $story->id,
                'title' => 'Test suite: ' . $story->title,
                'objective' => 'Cover the selected black-box test-design techniques for this user story.',
                'status' => 'needs_review',
                'case_count' => count($valid),
            ]);

            $created = [];
            foreach ($valid as $data) {
                $data['suite_id'] = $suite->id;
                $created[] = $story->testCases()->create($data);
            }

            $story->update(['is_generated' => true]);

            return [
                'suite' => $suite->fresh()->load('testCases'),
                'count' => count($created),
                'test_cases' => $created,
                'rejected' => $rejected,
            ];
        });
    }

    private function uniqueSuiteId(string $storyId): string
    {
        $base = 'SUITE-' . strtoupper($storyId);
        $candidate = $base;
        $suffix = 2;
        while (TestSuite::whereKey($candidate)->exists()) $candidate = $base . '-' . $suffix++;
        return $candidate;
    }

    private function uniqueTestCaseId(?string $requestedId, string $storyId, int $index): string
    {
        $base = preg_match('/^TC-[A-Z0-9-]+$/', (string) $requestedId)
            ? $requestedId : 'TC-' . strtoupper($storyId) . '-AI-' . ($index + 1);
        $candidate = $base;
        $suffix = 2;
        while (TestCaseModel::whereKey($candidate)->exists()) $candidate = $base . '-' . $suffix++;
        return $candidate;
    }
}
