<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    /**
     * List all projects.
     */
    public function index(): JsonResponse
    {
        $projects = Project::withCount('logs')
            ->orderByDesc('created_at')
            ->get();

        return response()->json($projects);
    }

    /**
     * Create a new project.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $project = Project::create([
            'name' => $request->name,
            'slug' => Project::generateSlug($request->name),
            'api_key' => Project::generateApiKey(),
            'settings' => $request->settings ?? [],
            'is_active' => true,
        ]);

        return response()->json($project, 201);
    }

    /**
     * Update a project.
     */
    public function update(Request $request, Project $project): JsonResponse
    {
        $request->validate([
            'name' => 'sometimes|string|max:255',
            'is_active' => 'sometimes|boolean',
            'settings' => 'sometimes|array',
        ]);

        if ($request->has('name')) {
            $project->name = $request->name;
        }
        if ($request->has('is_active')) {
            $project->is_active = $request->is_active;
        }
        if ($request->has('settings')) {
            $project->settings = $request->settings;
        }

        $project->save();

        return response()->json($project);
    }

    /**
     * Delete a project and its logs.
     */
    public function destroy(Project $project): JsonResponse
    {
        $project->logs()->delete();
        $project->delete();

        return response()->json(['message' => 'Project deleted.']);
    }

    /**
     * Regenerate API key for a project.
     */
    public function regenerateKey(Project $project): JsonResponse
    {
        $project->api_key = Project::generateApiKey();
        $project->save();

        return response()->json([
            'message' => 'API key regenerated.',
            'api_key' => $project->api_key,
        ]);
    }
}
