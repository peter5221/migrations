<?php

namespace App\Logging;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\LogRecord;
use Illuminate\Support\Facades\DB;

class DatabaseLogHandler extends AbstractProcessingHandler
{
    /**
     * Guard against recursive logging when the DB insert itself triggers a log.
     */
    private bool $writing = false;

    /**
     * Write the log record to the database.
     */
    protected function write(LogRecord $record): void
    {
        // Prevent infinite recursion if DB::table()->insert() triggers another log
        if ($this->writing) {
            return;
        }

        $this->writing = true;

        try {
            DB::table('system_logs')->insert([
                'level' => strtolower($record->level->name),
                'channel' => $record->channel,
                'message' => $record->message,
                'context' => json_encode($record->context),
                'extra' => json_encode($record->extra),
                'logged_at' => $record->datetime->format('Y-m-d H:i:s'),
                'created_at' => now()->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Silently fail — we don't want logging failures to crash the app
        } finally {
            $this->writing = false;
        }
    }
}
