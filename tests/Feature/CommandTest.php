<?php

use App\Enums\DeploymentStatus;
use App\Enums\DeploymentType;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;
use App\Services\Deploy\DeploymentPlanner;
use App\Services\Remote\CommandResult;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->project = Project::factory()->create(['active_release' => '20261114100000', 'web_user' => 'www-data']);
});

it('runs commands in the live release, as the site user, after a database backup', function () {
    $server = fakeServer();

    $this->actingAs($this->user)
        ->post(route('projects.commands.store', $this->project), [
            'commands' => "php artisan db:seed --force\r\nphp artisan optimize:clear",
            'backup' => true,
        ])
        ->assertRedirect();

    $run = Deployment::firstOrFail();

    expect($run->type)->toBe(DeploymentType::Command)
        ->and($run->status)->toBe(DeploymentStatus::Finished)
        ->and($run->steps->pluck('key')->all())->toBe(['db_backup', 'command'])
        ->and($run->steps->firstWhere('key', 'command')->script)->toBe("php artisan db:seed --force\nphp artisan optimize:clear")
        ->and($run->note)->toBe('php artisan db:seed --force')
        ->and($server->ran('cd "$CURRENT_PATH"'))->toBeTrue()
        ->and($server->ran('runuser -u "$WEB_USER"'))->toBeTrue()
        // Commands never change what is live.
        ->and($this->project->fresh()->active_release)->toBe('20261114100000');
});

it('skips the backup when it is not wanted', function () {
    fakeServer();

    $this->actingAs($this->user)
        ->post(route('projects.commands.store', $this->project), ['commands' => 'php artisan about', 'backup' => false]);

    expect(Deployment::firstOrFail()->steps->pluck('key')->all())->toBe(['command']);
});

it('refuses commands when nothing is live yet', function () {
    fakeServer();
    $this->project->update(['active_release' => null]);

    $this->actingAs($this->user)
        ->post(route('projects.commands.store', $this->project), ['commands' => 'php artisan about'])
        ->assertRedirect()
        ->assertInertiaFlash('error');

    expect(Deployment::count())->toBe(0);
});

it('needs at least one command', function () {
    $this->actingAs($this->user)
        ->post(route('projects.commands.store', $this->project), ['commands' => '  '])
        ->assertSessionHasErrors('commands');

    expect(Deployment::count())->toBe(0);
});

it('lists the recent runs with their commands', function () {
    fakeServer();
    app(DeploymentPlanner::class)->command($this->project, "php artisan migrate:status\n", false, $this->user);

    $this->actingAs($this->user)
        ->get(route('projects.commands.index', $this->project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('projects/Commands')
            ->has('runs', 1)
            ->where('runs.0.commands', 'php artisan migrate:status')
            ->where('runs.0.status', 'finished'));
});

it('runs the commands for real in current, with the project php, and stops at the first failing one', function () {
    $dir = sys_get_temp_dir().'/autodeploy-commands-'.uniqid();
    mkdir($dir.'/releases/r1', 0755, true);
    symlink($dir.'/releases/r1', $dir.'/current');
    file_put_contents($dir.'/fake-php', "#!/bin/sh\necho \"fake php \$*\"\n");
    chmod($dir.'/fake-php', 0755);

    $this->project->update(['deploy_path' => $dir, 'php_binary' => $dir.'/fake-php', 'web_user' => null]);

    $server = fakeServer(function (string $script) {
        $process = new Process(['bash', '-c', $script]);
        $process->run();

        return new CommandResult((int) $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    });

    $run = app(DeploymentPlanner::class)->command($this->project, "php artisan about\npwd\nfalse\necho never-printed", false, $this->user);
    $output = (string) $run->fresh()->steps->firstWhere('key', 'command')->output;

    expect($run->fresh()->status)->toBe(DeploymentStatus::Failed)
        ->and($output)->toContain('fake php artisan about')
        ->and($output)->toContain($dir.'/releases/r1')
        ->and($output)->toContain('$ false')
        ->and($output)->not->toContain('never-printed');
})->skip(PHP_OS_FAMILY === 'Windows', 'Runs the real command script in bash (Linux).');
