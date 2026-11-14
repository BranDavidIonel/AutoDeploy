<?php

namespace App\Http\Controllers\Projects;

use App\Enums\DeploymentType;
use App\Exceptions\DeployException;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use App\Services\Deploy\DeploymentPlanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Commands tab: run commands (a seeder, a cache clear…) in the live release without SSH.
 * They run in the queue like a deploy, so the browser goes to their live log.
 */
class CommandController extends Controller
{
    public function index(Project $project): Response
    {
        $runs = $project->deployments()
            ->where('type', DeploymentType::Command)
            ->with(['user', 'steps' => fn ($query) => $query->where('key', 'command')])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (Deployment $run) => [
                'id' => $run->id,
                'status' => $run->status->value,
                'status_label' => $run->status->label(),
                'commands' => (string) $run->steps->first()?->script,
                'user' => $run->user?->name,
                'created_at' => $run->created_at->toIso8601String(),
            ]);

        return Inertia::render('projects/Commands', [
            ...ProjectPage::props($project),
            'runs' => $runs,
        ]);
    }

    public function store(Request $request, Project $project, DeploymentPlanner $planner): RedirectResponse
    {
        $data = $request->validate([
            'commands' => ['required', 'string', 'max:5000'],
            'backup' => ['boolean'],
        ]);

        try {
            $deployment = $planner->command($project, $data['commands'], $request->boolean('backup'), $request->user());
        } catch (DeployException $e) {
            Inertia::flash('error', $e->getMessage());

            return back();
        }

        return to_route('deployments.show', $deployment);
    }
}
