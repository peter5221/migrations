<?php

namespace App\Http\Controllers;

use App\Services\MonitoringService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SseController extends Controller
{
    public function __construct(
        private MonitoringService $monitoring
    ) {}

    /**
     * Stream metrics and logs via Server-Sent Events.
     */
    public function stream(Request $request): StreamedResponse
    {
        $projectId = $request->input('project_id');

        return new StreamedResponse(function () use ($projectId) {
            // Disable output buffering
            if (ob_get_level()) {
                ob_end_clean();
            }

            $lastLogId = 0;
            $iterations = 0;
            $maxIterations = 150; // 5 minutes at 2s intervals

            while ($iterations < $maxIterations) {
                if (connection_aborted()) {
                    break;
                }

                // Send metrics
                $metrics = $this->monitoring->getAllMetrics($projectId);
                echo "event: metrics\n";
                echo "data: " . json_encode($metrics) . "\n\n";

                // Send new logs since last check
                $query = \App\Models\SystemLog::query()
                    ->where('id', '>', $lastLogId)
                    ->orderBy('id', 'asc')
                    ->limit(50);

                if ($projectId) {
                    $query->where('project_id', $projectId);
                }

                $newLogs = $query->get();

                if ($newLogs->isNotEmpty()) {
                    $lastLogId = $newLogs->last()->id;
                    echo "event: new-logs\n";
                    echo "data: " . json_encode($newLogs) . "\n\n";
                }

                // Send heartbeat
                echo "event: heartbeat\n";
                echo "data: " . json_encode(['time' => now()->toIso8601String()]) . "\n\n";

                if (ob_get_level()) {
                    ob_flush();
                }
                flush();

                $iterations++;
                sleep(2);
            }

            // Tell client to reconnect
            echo "event: reconnect\n";
            echo "data: {}\n\n";
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
