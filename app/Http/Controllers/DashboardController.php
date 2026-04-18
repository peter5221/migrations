<?php

namespace App\Http\Controllers;

use App\Models\SystemLog;
use App\Services\MonitoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private MonitoringService $monitoring
    ) {}

    /**
     * Show the main monitoring dashboard.
     */
    public function index()
    {
        $metrics = $this->monitoring->getAllMetrics();
        return view('dashboard', compact('metrics'));
    }

    /**
     * Return live metrics as JSON for AJAX polling.
     */
    public function metrics(): JsonResponse
    {
        return response()->json($this->monitoring->getAllMetrics());
    }

    /**
     * Return paginated, filterable log entries.
     */
    public function logs(Request $request): JsonResponse
    {
        $query = SystemLog::query()->orderByDesc('logged_at');

        // Filter by level
        if ($request->has('level') && $request->level !== 'all') {
            $query->ofLevel($request->level);
        }

        // Filter by channel
        if ($request->filled('channel')) {
            $query->ofChannel($request->channel);
        }

        // Search by message
        if ($request->filled('search')) {
            $query->where('message', 'like', '%' . $request->search . '%');
        }

        // Time range filter
        if ($request->filled('hours')) {
            $query->lastHours((int) $request->hours);
        }

        $logs = $query->paginate($request->input('per_page', 50));

        return response()->json($logs);
    }

    /**
     * Return full details for a specific log entry.
     */
    public function logDetails(int $id): JsonResponse
    {
        $log = SystemLog::findOrFail($id);
        return response()->json($log);
    }

    /**
     * Purge old log entries.
     */
    public function clearLogs(Request $request): JsonResponse
    {
        $days = $request->input('days', 7);
        $deleted = SystemLog::where('logged_at', '<', now()->subDays($days))->delete();

        return response()->json([
            'message' => "Cleared {$deleted} log entries older than {$days} days.",
            'deleted' => $deleted,
        ]);
    }

    /**
     * Retry a failed job.
     */
    public function retryJob(string $uuid): JsonResponse
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('queue:retry', ['id' => [$uuid]]);
            return response()->json(['message' => 'Job queued for retry.']);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Delete a failed job.
     */
    public function deleteJob(string $uuid): JsonResponse
    {
        try {
            \Illuminate\Support\Facades\DB::table('failed_jobs')->where('uuid', $uuid)->delete();
            return response()->json(['message' => 'Failed job deleted.']);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Generate sample log entries for demo/testing purposes.
     */
    public function seedLogs(): JsonResponse
    {
        $levels = ['debug', 'info', 'notice', 'warning', 'error', 'critical'];
        $channels = ['app', 'auth', 'queue', 'database', 'http'];
        $messages = [
            'debug' => [
                'Query executed in 12ms',
                'Cache key "users.list" resolved from store',
                'Route matched: GET /api/users',
                'Session started for request #a8f2c',
            ],
            'info' => [
                'User login successful',
                'Order #1042 created successfully',
                'Email notification sent to admin@example.com',
                'Scheduled task "cleanup" completed',
                'API rate limit check passed',
            ],
            'notice' => [
                'Deprecated method called: Model::findOrNew()',
                'Queue worker restarted due to memory limit',
                'Configuration cache cleared',
            ],
            'warning' => [
                'Slow query detected: SELECT * FROM users (took 850ms)',
                'Disk space below 20% threshold',
                'API rate limit approaching: 95/100 requests',
                'Failed login attempt for user admin@example.com',
                'Cache miss ratio above 40%',
            ],
            'error' => [
                'SQLSTATE[HY000]: Connection refused to database server',
                'Failed to send email: SMTP connection timeout',
                'Undefined index: user_id in OrderController.php line 142',
                'Payment gateway returned error: insufficient_funds',
                'File upload failed: exceeded maximum size of 10MB',
            ],
            'critical' => [
                'Database connection pool exhausted',
                'Out of memory: allocated 512MB',
                'Queue worker crashed with exit code 137',
            ],
        ];

        $entries = [];
        // Generate 50 sample log entries spread over the last 24 hours
        for ($i = 0; $i < 50; $i++) {
            $level = $levels[array_rand($levels)];
            $channel = $channels[array_rand($channels)];
            $msgOptions = $messages[$level];
            $message = $msgOptions[array_rand($msgOptions)];
            $loggedAt = now()->subMinutes(rand(1, 1440));

            $entries[] = [
                'level' => $level,
                'channel' => $channel,
                'message' => $message,
                'context' => json_encode(['request_id' => \Illuminate\Support\Str::uuid()->toString()]),
                'extra' => json_encode([]),
                'logged_at' => $loggedAt,
                'created_at' => $loggedAt,
            ];
        }

        SystemLog::insert($entries);

        return response()->json(['message' => '50 sample log entries created.']);
    }
}
