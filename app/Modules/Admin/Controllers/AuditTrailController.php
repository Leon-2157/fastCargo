<?php

namespace App\Modules\Admin\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class AuditTrailController extends Controller
{
    /**
     * Display immutable system audit logs with search & action filtering.
     */
    public function index(Request $request): View
    {
        $query = DB::table('adm_immutable_audit_trails')
            ->leftJoin('users', 'adm_immutable_audit_trails.actor_id', '=', 'users.id')
            ->select('adm_immutable_audit_trails.*', 'users.name as actor_name', 'users.email as actor_email')
            ->latest('adm_immutable_audit_trails.created_at');

        if ($request->filled('action') && strtoupper((string) $request->action) !== 'ALL') {
            $action = strtolower(trim((string) $request->action));
            $query->whereRaw('LOWER(adm_immutable_audit_trails.action) = ?', [$action]);
        }

        if ($request->filled('user_id')) {
            $userId = trim((string) $request->user_id);
            $query->where(function ($q) use ($userId): void {
                $q->where('adm_immutable_audit_trails.actor_id', $userId)
                    ->orWhere('adm_immutable_audit_trails.target_id', $userId);
            });
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term) {
                $q->where('adm_immutable_audit_trails.action', 'LIKE', "%{$term}%")
                    ->orWhere('adm_immutable_audit_trails.target_type', 'LIKE', "%{$term}%")
                    ->orWhere('adm_immutable_audit_trails.target_id', 'LIKE', "%{$term}%")
                    ->orWhere('adm_immutable_audit_trails.actor_id', 'LIKE', "%{$term}%")
                    ->orWhere('adm_immutable_audit_trails.ip_address', 'LIKE', "%{$term}%")
                    ->orWhere('adm_immutable_audit_trails.before', 'LIKE', "%{$term}%")
                    ->orWhere('adm_immutable_audit_trails.after', 'LIKE', "%{$term}%")
                    ->orWhere('users.name', 'LIKE', "%{$term}%")
                    ->orWhere('users.email', 'LIKE', "%{$term}%");
            });
        }

        $trails = $query->paginate(20)->withQueryString();

        $availableActions = DB::table('adm_immutable_audit_trails')
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return view('admin.immutable_audit_trails.index', [
            'role' => 'admin',
            'trails' => $trails,
            'availableActions' => $availableActions,
        ]);
    }
}
