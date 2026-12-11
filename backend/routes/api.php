<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\UserStoryController;
use App\Http\Controllers\Api\TestCaseController;
use App\Http\Controllers\Api\TestRunController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\TestSuiteController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| All API routes are prefixed with /api (handled by RouteServiceProvider).
*/

Route::get('/health', HealthController::class);
Route::get('/ai/models', [AiController::class, 'models']);
Route::get('/ai/knowledge-base', [AiController::class, 'knowledgeBase']);
Route::post('/ai/knowledge-base/reingest', [AiController::class, 'reingestKnowledgeBase']);

Route::apiResource('user-stories', UserStoryController::class);
Route::get('/test-suites', [TestSuiteController::class, 'index']);
Route::get('/test-suites/{id}', [TestSuiteController::class, 'show']);
Route::post('/test-suites/{id}/run', [TestSuiteController::class, 'run']);
Route::post('/user-stories/{user_story}/generate-suite', [UserStoryController::class, 'generateSuite']);
Route::get('/ai/generation-jobs/{jobId}', [UserStoryController::class, 'generationStatus']);
Route::post('/user-stories/{user_story}/generate-test-cases', [UserStoryController::class, 'generateTestCases']);
Route::post('/test-cases/{test_case}/generate-code', [TestCaseController::class, 'generateCode']);
Route::post('/test-cases/{test_case}/regenerate', [TestCaseController::class, 'regenerate']);
Route::post('/test-cases/{test_case}/run', [TestCaseController::class, 'run']);
Route::apiResource('test-cases', TestCaseController::class);
Route::apiResource('test-runs', TestRunController::class)->only([
    'index', 'show', 'store', 'destroy',
]);
