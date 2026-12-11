<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class HealthController extends Controller
{
    /**
     * Invoke the health check.
     */
    public function __invoke(): JsonResponse
    {
        $status = [
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
        ];
        // Test DB connection
        try {
            DB::connection()->getPdo();
            $status['database'] = 'connected';
        } catch (\Exception $e) {
            $status['database'] = 'error';
            $status['db_error'] = $e->getMessage();
        }

        $status['services'] = [
            'backend' => ['status' => 'ok', 'message' => 'Laravel API responding'],
            'database' => ['status' => $status['database'], 'message' => 'PostgreSQL connection'],
        ];

        try {
            $ai = Http::timeout(3)->get(rtrim(config('services.ai.url'), '/') . '/health');
            $aiData = $ai->json() ?: [];
            $status['services']['ai'] = [
                'status' => $ai->successful() ? ($aiData['status'] ?? 'ok') : 'error',
                'message' => $aiData['service'] ?? 'AI service',
                'checks' => $aiData['checks'] ?? [],
            ];
        } catch (\Throwable $e) {
            $status['services']['ai'] = ['status' => 'offline', 'message' => $e->getMessage()];
        }
        return response()->json($status);
    }
}
