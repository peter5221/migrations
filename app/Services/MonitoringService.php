<?php

namespace App\Services;

use App\Models\SystemLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class MonitoringService
{
    /**
     * Get all dashboard metrics in one call.
     */
    public function getAllMetrics(): array
    {
        return [
            'queue' => $this->getQueueMetrics(),
            'database' => $this->getDatabaseHealth(),
            'errors' => $this->getErrorMetrics(),
            'system' => $this->getSystemInfo(),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    /**
     * Get queue job statistics.
     */
    public function getQueueMetrics(): array
    {
        $pendingJobs = 0;
        $failedJobs = 0;
        $recentFailed = [];
        $queueDistribution = [];
        $jobBatches = [];

        try {
            // Pending jobs
            $pendingJobs = DB::table('jobs')->count();

            // Queue distribution
            $queueDistribution = DB::table('jobs')
                ->select('queue', DB::raw('count(*) as count'))
                ->groupBy('queue')
                ->get()
                ->toArray();

            // Failed jobs count
            $failedJobs = DB::table('failed_jobs')->count();

            // Recent failed jobs
            $recentFailed = DB::table('failed_jobs')
                ->orderByDesc('failed_at')
                ->limit(20)
                ->get()
                ->map(function ($job) {
                    $payload = json_decode($job->payload, true);
                    return [
                        'id' => $job->id,
                        'uuid' => $job->uuid,
                        'queue' => $job->queue,
                        'job_name' => $payload['displayName'] ?? 'Unknown',
                        'exception' => \Illuminate\Support\Str::limit($job->exception, 300),
                        'failed_at' => $job->failed_at,
                    ];
                })
                ->toArray();

            // Job batches
            if (\Illuminate\Support\Facades\Schema::hasTable('job_batches')) {
                $jobBatches = DB::table('job_batches')
                    ->orderByDesc('created_at')
                    ->limit(10)
                    ->get()
                    ->map(function ($batch) {
                        return [
                            'id' => $batch->id,
                            'name' => $batch->name,
                            'total_jobs' => $batch->total_jobs,
                            'pending_jobs' => $batch->pending_jobs,
                            'failed_jobs' => $batch->failed_jobs,
                            'progress' => $batch->total_jobs > 0
                                ? round((($batch->total_jobs - $batch->pending_jobs) / $batch->total_jobs) * 100, 1)
                                : 0,
                            'created_at' => $batch->created_at,
                            'finished_at' => $batch->finished_at,
                        ];
                    })
                    ->toArray();
            }
        } catch (\Throwable $e) {
            // Tables may not exist yet
        }

        return [
            'pending' => $pendingJobs,
            'failed' => $failedJobs,
            'distribution' => $queueDistribution,
            'recent_failed' => $recentFailed,
            'batches' => $jobBatches,
        ];
    }

    /**
     * Check database health and return metrics.
     */
    public function getDatabaseHealth(): array
    {
        $status = 'healthy';
        $latency = 0;
        $tables = [];
        $dbSize = 0;
        $connection = config('database.default');

        try {
            // Measure query latency
            $start = microtime(true);
            DB::select('SELECT 1');
            $latency = round((microtime(true) - $start) * 1000, 2);

            // Get table info
            if ($connection === 'sqlite') {
                $tableList = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
                foreach ($tableList as $t) {
                    $count = DB::table($t->name)->count();
                    $tables[] = [
                        'name' => $t->name,
                        'rows' => $count,
                    ];
                }

                // Database file size
                $dbPath = database_path('database.sqlite');
                if (file_exists($dbPath)) {
                    $dbSize = filesize($dbPath);
                }
            } else {
                // MySQL / PostgreSQL
                $tableList = DB::select('SHOW TABLES');
                foreach ($tableList as $t) {
                    $tableName = array_values((array) $t)[0];
                    $count = DB::table($tableName)->count();
                    $tables[] = [
                        'name' => $tableName,
                        'rows' => $count,
                    ];
                }
            }

            // Determine health status based on latency
            if ($latency > 500) {
                $status = 'critical';
            } elseif ($latency > 100) {
                $status = 'warning';
            }
        } catch (\Throwable $e) {
            $status = 'critical';
        }

        return [
            'status' => $status,
            'latency_ms' => $latency,
            'connection' => $connection,
            'tables' => $tables,
            'size_bytes' => $dbSize,
            'size_formatted' => $this->formatBytes($dbSize),
        ];
    }

    /**
     * Get error metrics from system logs.
     */
    public function getErrorMetrics(): array
    {
        $errors24h = 0;
        $warnings24h = 0;
        $errorsByHour = [];
        $errorsByLevel = [];

        try {
            $errors24h = SystemLog::errors()->lastHours(24)->count();
            $warnings24h = SystemLog::warnings()->lastHours(24)->count() - $errors24h;

            // Errors by hour (last 24h)
            $hourlyData = SystemLog::errors()
                ->where('logged_at', '>=', now()->subHours(24))
                ->selectRaw("strftime('%H', logged_at) as hour, count(*) as count")
                ->groupBy('hour')
                ->orderBy('hour')
                ->pluck('count', 'hour')
                ->toArray();

            // Fill all 24 hours
            for ($i = 0; $i < 24; $i++) {
                $h = str_pad($i, 2, '0', STR_PAD_LEFT);
                $errorsByHour[] = [
                    'hour' => $h . ':00',
                    'count' => $hourlyData[$h] ?? 0,
                ];
            }

            // Distribution by level
            $errorsByLevel = SystemLog::lastHours(24)
                ->selectRaw('level, count(*) as count')
                ->groupBy('level')
                ->pluck('count', 'level')
                ->toArray();
        } catch (\Throwable $e) {
            // system_logs table may not exist yet
            for ($i = 0; $i < 24; $i++) {
                $h = str_pad($i, 2, '0', STR_PAD_LEFT);
                $errorsByHour[] = ['hour' => $h . ':00', 'count' => 0];
            }
        }

        return [
            'errors_24h' => $errors24h,
            'warnings_24h' => $warnings24h,
            'by_hour' => $errorsByHour,
            'by_level' => $errorsByLevel,
        ];
    }

    /**
     * Get system information.
     */
    public function getSystemInfo(): array
    {
        return [
            'php_version' => phpversion(),
            'laravel_version' => app()->version(),
            'environment' => app()->environment(),
            'debug_mode' => config('app.debug'),
            'server_time' => now()->toDateTimeString(),
            'timezone' => config('app.timezone'),
            'memory_usage' => $this->formatBytes(memory_get_usage(true)),
            'memory_peak' => $this->formatBytes(memory_get_peak_usage(true)),
            'disk_free' => $this->formatBytes(disk_free_space(base_path())),
            'disk_total' => $this->formatBytes(disk_total_space(base_path())),
            'uptime' => $this->getUptime(),
            'cache_driver' => config('cache.default'),
            'queue_driver' => config('queue.default'),
            'session_driver' => config('session.driver'),
        ];
    }

    /**
     * Get system uptime string.
     */
    private function getUptime(): string
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            try {
                $output = shell_exec('wmic os get lastbootuptime');
                if ($output) {
                    $lines = explode("\n", trim($output));
                    if (isset($lines[1])) {
                        $bootTime = trim($lines[1]);
                        $year = substr($bootTime, 0, 4);
                        $month = substr($bootTime, 4, 2);
                        $day = substr($bootTime, 6, 2);
                        $hour = substr($bootTime, 8, 2);
                        $min = substr($bootTime, 10, 2);
                        $sec = substr($bootTime, 12, 2);
                        $boot = Carbon::create($year, $month, $day, $hour, $min, $sec);
                        return $boot->diffForHumans(null, true) . ' ago';
                    }
                }
            } catch (\Throwable $e) {
                // Fallback
            }
            return 'N/A (Windows)';
        }

        try {
            $uptime = @file_get_contents('/proc/uptime');
            if ($uptime) {
                $seconds = (int) explode(' ', $uptime)[0];
                return Carbon::now()->subSeconds($seconds)->diffForHumans(null, true) . ' ago';
            }
        } catch (\Throwable $e) {
            // Fallback
        }

        return 'N/A';
    }

    /**
     * Format bytes to human-readable string.
     */
    private function formatBytes($bytes, int $precision = 2): string
    {
        $bytes = (int) $bytes;
        if ($bytes <= 0) return '0 B';

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = floor(log($bytes) / log(1024));
        $pow = min($pow, count($units) - 1);

        return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
    }
}
