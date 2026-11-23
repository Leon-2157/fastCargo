<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\SystemHealthService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class SystemHealthController
{
    public function index(): View
    {
        $jobs = DB::table(config('queue.failed.table', 'failed_jobs'))->latest('failed_at')
            ->paginate(15, ['uuid', 'connection', 'queue', 'failed_at']);

        return view('admin.system_health.index', ['role' => 'admin', 'jobs' => $jobs]);
    }

    public function json(SystemHealthService $service): JsonResponse
    {
        return response()->json($service->status())->header('Cache-Control', 'no-store');
    }

    public function retry(Request $request, string $job): RedirectResponse
    {
        abort_unless(DB::table(config('queue.failed.table', 'failed_jobs'))->where('uuid', $job)->exists(), 404);

        return $this->run($request, 'queue:retry', ['id' => [$job]], 'FAILED_JOB_RETRIED', $job);
    }

    public function retryAll(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted']);

        return $this->run($request, 'queue:retry', ['id' => ['all']], 'FAILED_JOBS_RETRIED');
    }

    public function flush(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted']);

        return $this->run($request, 'queue:flush', [], 'FAILED_JOBS_FLUSHED');
    }

    private function run(Request $request, string $command, array $args, string $action, ?string $job = null): RedirectResponse
    {
        $success = Artisan::call($command, $args) === 0;
        AuditLogService::record($action, 'failed_jobs', $job, null, ['success' => $success], $request);

        return $success ? back()->with('success', 'Queue action completed.') : back()->withErrors(['queue' => 'The queue action could not be completed.']);
    }
}
