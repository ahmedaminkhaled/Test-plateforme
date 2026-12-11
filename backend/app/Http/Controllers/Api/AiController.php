<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class AiController extends Controller
{
    public function knowledgeBase(): JsonResponse
    {
        return $this->proxy('get', '/knowledge-base', 15, 'Unable to inspect the knowledge base.');
    }

    public function reingestKnowledgeBase(): JsonResponse
    {
        return $this->proxy('post', '/knowledge-base/reingest', 120, 'Knowledge-base re-ingestion failed.');
    }

    public function models(): JsonResponse
    {
        return $this->proxy('get', '/models', 10, 'Unable to fetch AI provider models.');
    }

    private function proxy(string $method, string $path, int $timeout, string $failureMessage): JsonResponse
    {
        try {
            $response = Http::timeout($timeout)
                ->{$method}(rtrim(config('services.ai.url'), '/') . $path);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => 'AI service is offline. Start it on port 8001, then refresh this page.',
            ], 502);
        }

        if ($response->failed()) {
            return response()->json([
                'message' => $failureMessage,
                'detail' => $response->json('detail', $response->body()),
            ], $response->status() >= 400 && $response->status() < 500 ? $response->status() : 502);
        }

        return response()->json($response->json());
    }
}
