<?php

namespace App\Http\Controllers;

use App\Models\SystemLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    /**
     * Ingest a single log entry via API key.
     *
     * POST /api/v1/logs
     * Headers: X-API-Key: mk_xxx
     * Body: { "level": "error", "message": "...", "channel": "app", "context": {} }
     */
    public function ingest(Request $request): JsonResponse
    {
        $request->validate([
            'level' => 'required|string|in:debug,info,notice,warning,error,critical,alert,emergency',
            'message' => 'required|string|max:10000',
            'channel' => 'nullable|string|max:100',
            'context' => 'nullable|array',
            'extra' => 'nullable|array',
        ]);

        $project = $request->attributes->get('project');

        $log = SystemLog::create([
            'project_id' => $project->id,
            'level' => $request->level,
            'channel' => $request->channel ?? 'external',
            'message' => $request->message,
            'context' => $request->context,
            'extra' => $request->extra,
            'logged_at' => now(),
            'created_at' => now(),
        ]);

        return response()->json([
            'message' => 'Log entry created.',
            'id' => $log->id,
        ], 201);
    }

    /**
     * Ingest multiple log entries in batch.
     *
     * POST /api/v1/logs/batch
     * Body: { "logs": [ { "level": "error", "message": "..." }, ... ] }
     */
    public function batchIngest(Request $request): JsonResponse
    {
        $request->validate([
            'logs' => 'required|array|max:100',
            'logs.*.level' => 'required|string|in:debug,info,notice,warning,error,critical,alert,emergency',
            'logs.*.message' => 'required|string|max:10000',
            'logs.*.channel' => 'nullable|string|max:100',
            'logs.*.context' => 'nullable|array',
            'logs.*.extra' => 'nullable|array',
            'logs.*.logged_at' => 'nullable|date',
        ]);

        $project = $request->attributes->get('project');
        $entries = [];

        foreach ($request->logs as $log) {
            $entries[] = [
                'project_id' => $project->id,
                'level' => $log['level'],
                'channel' => $log['channel'] ?? 'external',
                'message' => $log['message'],
                'context' => json_encode($log['context'] ?? []),
                'extra' => json_encode($log['extra'] ?? []),
                'logged_at' => $log['logged_at'] ?? now(),
                'created_at' => now(),
            ];
        }

        SystemLog::insert($entries);

        return response()->json([
            'message' => count($entries) . ' log entries created.',
            'count' => count($entries),
        ], 201);
    }

    /**
     * Health check endpoint.
     */
    public function health(Request $request): JsonResponse
    {
        $project = $request->attributes->get('project');

        return response()->json([
            'status' => 'ok',
            'project' => $project->name,
            'logs_count' => SystemLog::where('project_id', $project->id)->count(),
        ]);
    }
}
