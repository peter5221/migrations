<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Project extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'api_key',
        'settings',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Generate a unique API key.
     */
    public static function generateApiKey(): string
    {
        return 'mk_' . bin2hex(random_bytes(24));
    }

    /**
     * Generate a slug from the project name.
     */
    public static function generateSlug(string $name): string
    {
        $slug = Str::slug($name);
        $original = $slug;
        $counter = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $original . '-' . $counter++;
        }
        return $slug;
    }

    /**
     * Relationship to system logs.
     */
    public function logs(): HasMany
    {
        return $this->hasMany(SystemLog::class);
    }

    /**
     * Scope to filter only active projects.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
