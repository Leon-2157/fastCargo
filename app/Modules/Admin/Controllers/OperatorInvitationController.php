<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\InitialGatewayService;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OperatorInvitationController extends Controller
{
    /**
     * Display a listing of operator applications.
     */
    public function index(Request $request): View
    {
        $query = AdmOperatorInvitation::with(['assignedHub', 'proposedBy'])->latest();

        if ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('status', $request->status);
        }

        $invitations = $query->paginate(15)->withQueryString();
        $hubs = Port::activeApproved()->orderBy('country_code')->orderBy('name')->get(['id', 'name', 'city', 'country_code']);

        $stats = [
            'pending' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_PENDING_REVIEW)->count(),
            'invited' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)->count(),
            'registered' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_REGISTERED)->count(),
            'rejected' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_REJECTED)->count(),
        ];

        return view('admin.operator_invitations.index', [
            'role' => 'admin',
            'invitations' => $invitations,
            'hubs' => $hubs,
            'stats' => $stats,
        ]);
    }

    /**
     * Create a direct Admin invitation for either Country Operator (ON) or Hub Officer (PJH).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'assigned_scope_level' => ['required', 'in:COUNTRY_OPERATOR,HUB_OPERATOR'],
            'assigned_country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'assigned_hub_id' => ['nullable', 'required_if:assigned_scope_level,HUB_OPERATOR', 'string', 'exists:ports,id'],
            'assigned_role_tier' => ['nullable', 'in:OPERATOR_DOMESTIC,OPERATOR_INTERNATIONAL'],
        ]);

        $scopeLevel = $validated['assigned_scope_level'];
        $countryCode = strtoupper(trim($validated['assigned_country_code']));
        $hubId = $scopeLevel === OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR ? null : $validated['assigned_hub_id'];
        $hub = $hubId ? Port::find($hubId) : null;
        $roleTier = $validated['assigned_role_tier']
            ?? ($scopeLevel === OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR ? 'OPERATOR_INTERNATIONAL' : 'OPERATOR_DOMESTIC');

        $invitation = AdmOperatorInvitation::create([
            'id' => Str::uuid()->toString(),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'hub_name' => $hub ? $hub->name : "{$countryCode} National Desk",
            'city' => $hub ? $hub->city : $countryCode,
            'status' => AdmOperatorInvitation::STATUS_PENDING_REVIEW,
            'assigned_scope_level' => $scopeLevel,
            'assigned_country_code' => $countryCode,
            'assigned_hub_id' => $hubId,
            'assigned_role_tier' => $roleTier,
        ]);

        $registrationUrl = $this->issueInvitation($invitation, $hubId, $roleTier, $scopeLevel, $countryCode);

        AuditLogService::record(
            'OPERATOR_DIRECT_INVITED',
            'adm_operator_invitations',
            (string) $invitation->id,
            null,
            [
                'scope_level' => $scopeLevel,
                'country_code' => $countryCode,
                'assigned_hub_id' => $hubId,
            ],
            $request
        );

        return back()->with('success', "Direct invitation issued. Registration URL: {$registrationUrl}");
    }

    /**
     * Display a specific operator application.
     */
    public function show(string $id): View
    {
        $invitation = AdmOperatorInvitation::with(['assignedHub', 'invitedByAdmin', 'proposedBy'])->findOrFail($id);
        $hubs = Port::orderBy('country_code')->orderBy('name')->get(['id', 'name', 'city', 'country_code']);

        return view('admin.operator_invitations.show', [
            'role' => 'admin',
            'invitation' => $invitation,
            'hubs' => $hubs,
        ]);
    }

    /**
     * Approve operator application, generate a 7-day onboarding token, and queue WhatsApp notification.
     */
    public function approve(Request $request, string $id, InitialGatewayService $gateway): RedirectResponse
    {
        $invitation = AdmOperatorInvitation::findOrFail($id);

        if ($invitation->status === AdmOperatorInvitation::STATUS_REGISTERED) {
            return back()->with('warning', 'This applicant has already completed operator registration.');
        }

        $validated = $request->validate([
            'assigned_scope_level' => ['nullable', 'in:COUNTRY_OPERATOR,HUB_OPERATOR'],
            'assigned_country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'assigned_hub_id' => ['nullable', 'string', 'exists:ports,id'],
            'assigned_role_tier' => ['nullable', 'string', 'in:OPERATOR_DOMESTIC,OPERATOR_INTERNATIONAL'],
        ]);

        $scopeLevel = $validated['assigned_scope_level']
            ?? $invitation->assigned_scope_level
            ?? OpsOperatorProfile::SCOPE_HUB_OPERATOR;

        $isHubOfficer = $scopeLevel === OpsOperatorProfile::SCOPE_HUB_OPERATOR;
        $hubId = $isHubOfficer ? ($validated['assigned_hub_id'] ?? $invitation->assigned_hub_id) : null;
        $hubCountry = $hubId ? Port::whereKey($hubId)->value('country_code') : null;
        $rawCountry = $validated['assigned_country_code'] ?? $invitation->assigned_country_code ?? $hubCountry ?? ($isHubOfficer ? 'ID' : null);
        $countryCode = app(CountryDirectoryService::class)->code($rawCountry);
        if (! $countryCode) {
            return back()->withErrors(['assigned_country_code' => 'Choose a valid country.'])->withInput();
        }

        $initialize = $request->boolean('initialize_gateway')
            || ($isHubOfficer && ! $hubId && Port::where('country_code', $countryCode)->doesntExist());
        $gatewayId = $gateway->assign($invitation, $countryCode, $hubId, $initialize);
        $hubId = $isHubOfficer ? ($gatewayId ?? Port::activeApproved()->where('country_code', $countryCode)->orderBy('id')->value('id')) : null;

        $previousStatus = $invitation->status;
        $roleTier = $validated['assigned_role_tier']
            ?? ($scopeLevel === OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR ? 'OPERATOR_INTERNATIONAL' : ($invitation->assigned_role_tier ?: 'OPERATOR_INTERNATIONAL'));

        $registrationUrl = $this->issueInvitation($invitation, $hubId, $roleTier, $scopeLevel, $countryCode);

        AuditLogService::record(
            'OPERATOR_APPLICATION_APPROVED',
            'adm_operator_invitations',
            (string) $invitation->id,
            ['status' => $previousStatus, 'email' => $invitation->email],
            [
                'status' => AdmOperatorInvitation::STATUS_INVITATION_SENT,
                'email' => $invitation->email,
                'assigned_scope_level' => $scopeLevel,
                'assigned_country_code' => $countryCode,
                'assigned_hub_id' => $hubId,
                'assigned_role_tier' => $roleTier,
            ],
            $request
        );

        return back()->with('success', "Application approved. Onboarding registration link generated: {$registrationUrl}");
    }

    /**
     * Reject operator application and invalidate any existing onboarding token.
     */
    public function reject(Request $request, string $id): RedirectResponse
    {
        $invitation = AdmOperatorInvitation::findOrFail($id);

        if ($invitation->status === AdmOperatorInvitation::STATUS_REGISTERED) {
            return back()->with('warning', 'Cannot reject an application that has already completed registration.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $previousStatus = $invitation->status;

        $invitation->update([
            'status' => AdmOperatorInvitation::STATUS_REJECTED,
            'invitation_token' => null,
            'expires_at' => null,
            'invited_by_admin_id' => auth('admin')->id(),
            'rejection_reason' => $validated['rejection_reason'] ?? null,
        ]);

        AuditLogService::record(
            'OPERATOR_APPLICATION_REJECTED',
            'adm_operator_invitations',
            (string) $invitation->id,
            ['status' => $previousStatus, 'email' => $invitation->email],
            [
                'status' => AdmOperatorInvitation::STATUS_REJECTED,
                'email' => $invitation->email,
                'rejection_reason' => $validated['rejection_reason'] ?? null,
            ],
            $request
        );

        return back()->with('warning', "Application for {$invitation->name} ({$invitation->email}) marked as REJECTED.");
    }

    /**
     * Regenerate the onboarding invitation token for another 7 days and resend WhatsApp notification.
     */
    public function resend(Request $request, string $id): RedirectResponse
    {
        $invitation = AdmOperatorInvitation::findOrFail($id);

        if ($invitation->status === AdmOperatorInvitation::STATUS_REGISTERED) {
            return back()->with('warning', 'Cannot renew token: operator has already completed registration.');
        }

        if ($invitation->status === AdmOperatorInvitation::STATUS_REJECTED) {
            return back()->with('warning', 'Cannot renew token for a rejected application. Approve the application first.');
        }

        $hubId = $invitation->assigned_hub_id;
        $scopeLevel = $invitation->assigned_scope_level ?: OpsOperatorProfile::SCOPE_HUB_OPERATOR;
        $countryCode = $invitation->assigned_country_code;
        $roleTier = $invitation->assigned_role_tier ?: 'OPERATOR_INTERNATIONAL';

        $registrationUrl = $this->issueInvitation($invitation, $hubId, $roleTier, $scopeLevel, $countryCode);

        AuditLogService::record(
            'OPERATOR_INVITATION_RESENT',
            'adm_operator_invitations',
            (string) $invitation->id,
            ['email' => $invitation->email],
            [
                'status' => AdmOperatorInvitation::STATUS_INVITATION_SENT,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
            ],
            $request
        );

        return back()->with('success', "New onboarding token generated: {$registrationUrl}");
    }

    /**
     * Issue or renew a 7-day onboarding invitation token and queue the WhatsApp alert.
     */
    private function issueInvitation(
        AdmOperatorInvitation $invitation,
        ?string $hubId,
        string $roleTier,
        string $scopeLevel = OpsOperatorProfile::SCOPE_HUB_OPERATOR,
        ?string $countryCode = null
    ): string {
        $token = Str::random(40);

        $invitation->update([
            'status' => AdmOperatorInvitation::STATUS_INVITATION_SENT,
            'invitation_token' => $token,
            'expires_at' => now()->addDays(7),
            'assigned_scope_level' => $scopeLevel,
            'assigned_country_code' => $countryCode,
            'assigned_hub_id' => $hubId,
            'assigned_role_tier' => $roleTier,
            'invited_by_admin_id' => auth('admin')->id(),
            'rejection_reason' => null,
        ]);

        $registrationUrl = $this->buildRegistrationUrl($token);

        WaNotificationService::notifyOperatorApplicationApproved($invitation, $registrationUrl);

        return $registrationUrl;
    }

    private function buildRegistrationUrl(string $token): string
    {
        return rtrim((string) config('app.portal_urls.operator', 'http://operator.fastcargo.local:8080'), '/')."/register/{$token}";
    }
}
