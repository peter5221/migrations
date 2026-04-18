<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'level',
        'channel',
        'message',
        'context',
        'extra',
        'logged_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'extra' => 'array',
            'logged_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Scope to filter by log level.
     */
    public function scopeOfLevel($query, string $level)
    {
        return $query->where('level', $level);
    }

    /**
     * Scope to filter by channel.
     */
    public function scopeOfChannel($query, string $channel)
    {
        return $query->where('channel', $channel);
    }

    /**
     * Scope to filter logs from the last N hours.
     */
    public function scopeLastHours($query, int $hours)
    {
        return $query->where('logged_at', '>=', now()->subHours($hours));
    }

    /**
     * Scope to filter only error-level and above.
     */
    public function scopeErrors($query)
    {
        return $query->whereIn('level', ['emergency', 'alert', 'critical', 'error']);
    }

    /**
     * Scope to filter warnings and above.
     */
    public function scopeWarnings($query)
    {
        return $query->whereIn('level', ['emergency', 'alert', 'critical', 'error', 'warning']);
    }

    /**
     * Get the color associated with this log level.
     */
    public function getLevelColorAttribute(): string
    {
        return match ($this->level) {
            'emergency', 'alert', 'critical' => '#ef4444',
            'error' => '#f87171',
            'warning' => '#f59e0b',
            'notice' => '#06b6d4',
            'info' => '#3b82f6',
            'debug' => '#6b7280',
            default => '#9ca3af',
        };
    }
}
