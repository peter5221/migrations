<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateApiKey
{
    /**
     * Validate X-API-Key header against projects table.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-API-Key');

        if (!$apiKey) {
            return response()->json([
                'error' => 'Missing API key. Include X-API-Key header.',
            ], 401);
        }

        $project = Project::where('api_key', $apiKey)->where('is_active', true)->first();

        if (!$project) {
            return response()->json([
                'error' => 'Invalid or inactive API key.',
            ], 403);
        }

        // Inject project into the request
        $request->merge(['_project' => $project]);
        $request->attributes->set('project', $project);

        return $next($request);
    }
}
