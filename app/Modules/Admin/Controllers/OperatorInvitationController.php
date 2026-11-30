<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Admin\Services\InitialGatewayService;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\MailSettingsService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class OperatorInvitationController extends Controller
{
    /**
     * Display a listing of inbound Country Operator applications from the public Landing Page.
     */
    public function index(Request $request): View
    {
        $query = AdmOperatorInvitation::latest();

        if ($request->filled('status') && $request->status !== 'ALL') {
            $status = strtoupper(trim((string) $request->status));
            if ($status === AdmOperatorInvitation::STATUS_EXPIRED) {
                $query->where(function ($q): void {
                    $q->where('status', AdmOperatorInvitation::STATUS_EXPIRED)
                        ->orWhere(fn ($sub) => $sub->where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
                            ->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now()));
                });
            } elseif ($status === AdmOperatorInvitation::STATUS_INVITATION_SENT) {
                $query->where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term): void {
                $q->where('name', 'LIKE', "%{$term}%")
                    ->orWhere('email', 'LIKE', "%{$term}%")
                    ->orWhere('phone', 'LIKE', "%{$term}%")
                    ->orWhere('hub_name', 'LIKE', "%{$term}%")
                    ->orWhere('city', 'LIKE', "%{$term}%")
                    ->orWhere('assigned_country_code', 'LIKE', "%{$term}%");
            });
        }

        $invitations = $query->paginate(15)->withQueryString();
        $occupiedCountries = OpsOperatorProfile::whereNotNull('country_code')
            ->pluck('country_code')
            ->map(fn ($cc) => strtoupper((string) $cc))
            ->unique()
            ->values()
            ->all();

        $stats = [
            'pending' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_PENDING_REVIEW)->count(),
            'invited' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->count(),
            'expired' => AdmOperatorInvitation::where(function ($q): void {
                $q->where('status', AdmOperatorInvitation::STATUS_EXPIRED)
                    ->orWhere(fn ($sub) => $sub->where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<=', now()));
            })->count(),
            'registered' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_REGISTERED)->count(),
            'rejected' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_REJECTED)->count(),
        ];

        return view('admin.operator_invitations.index', [
            'role' => 'admin',
            'invitations' => $invitations,
            'occupiedCountries' => $occupiedCountries,
            'stats' => $stats,
            'totalAll' => AdmOperatorInvitation::count(),
        ]);
    }

    /**
     * Display a specific Country Operator application.
     */
    public function show(string $id): View
    {
        $invitation = AdmOperatorInvitation::with(['assignedHub', 'invitedByAdmin'])->findOrFail($id);
        $occupiedCountries = OpsOperatorProfile::whereNotNull('country_code')
            ->pluck('country_code')
            ->map(fn ($cc) => strtoupper((string) $cc))
            ->unique()
            ->values()
            ->all();

        return view('admin.operator_invitations.show', [
            'role' => 'admin',
            'invitation' => $invitation,
            'occupiedCountries' => $occupiedCountries,
        ]);
    }

    /**
     * Approve Country Operator application, enforce 1-country-1-account, generate 7-day onboarding token, and queue notifications.
     */
    public function approve(Request $request, string $id, InitialGatewayService $gateway, CorridorCacheService $cache): RedirectResponse
    {
        $invitation = AdmOperatorInvitation::findOrFail($id);

        if ($invitation->status === AdmOperatorInvitation::STATUS_REGISTERED) {
            return back()->with('warning', __('This applicant has already completed operator registration.'));
        }

        $validated = $request->validate([
            'assigned_country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
        ]);

        $rawCountry = $validated['assigned_country_code']
            ?? $invitation->assigned_country_code
            ?? $invitation->assignedHub?->country_code;
        $countryCode = app(CountryDirectoryService::class)->code($rawCountry);
        if (! $countryCode) {
            return back()->withErrors(['assigned_country_code' => __('Choose a valid country.')])->withInput();
        }
        $countryCode = strtoupper($countryCode);

        if (OpsOperatorProfile::where('country_code', $countryCode)->exists()) {
            return back()->withErrors([
                'assigned_country_code' => __('Country :country already has a registered National Operator. Delete the existing operator account first before approving a replacement.', ['country' => $countryCode]),
            ])->withInput();
        }

        $activeOtherInvite = AdmOperatorInvitation::query()
            ->where('id', '!=', $invitation->id)
            ->where('assigned_country_code', $countryCode)
            ->where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        if ($activeOtherInvite) {
            return back()->withErrors([
                'assigned_country_code' => __('Another active onboarding invitation is already open for country :country. Reject it before approving a new applicant.', ['country' => $countryCode]),
            ])->withInput();
        }

        if ($request->boolean('initialize_gateway')) {
            $gateway->assign($invitation, $countryCode, null, true);
        }

        $previousStatus = $invitation->status;
        $scopeLevel = OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR;
        $roleTier = 'OPERATOR_INTERNATIONAL';

        $registrationUrl = $this->issueInvitation($invitation, null, $roleTier, $scopeLevel, $countryCode);
        $cache->forgetAll();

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
                'assigned_hub_id' => null,
                'assigned_role_tier' => $roleTier,
            ],
            $request
        );

        return back()->with('success', __('Application approved. Onboarding registration link generated: :url', ['url' => $registrationUrl]));
    }

    /**
     * Reject operator application and invalidate any existing onboarding token.
     */
    public function reject(Request $request, string $id): RedirectResponse
    {
        $invitation = AdmOperatorInvitation::findOrFail($id);

        if ($invitation->status === AdmOperatorInvitation::STATUS_REGISTERED) {
            return back()->with('warning', __('Cannot reject an application that has already completed registration.'));
        }

        if ($invitation->status === AdmOperatorInvitation::STATUS_REJECTED) {
            return back()->with('info', __('Application for :name (:email) is already rejected.', ['name' => $invitation->name, 'email' => $invitation->email]));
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

        return back()->with('warning', __('Application for :name (:email) marked as REJECTED.', ['name' => $invitation->name, 'email' => $invitation->email]));
    }

    /**
     * Regenerate the onboarding invitation token for another 7 days and resend WhatsApp + Email notifications.
     */
    public function resend(Request $request, string $id): RedirectResponse
    {
        $invitation = AdmOperatorInvitation::findOrFail($id);

        if ($invitation->status === AdmOperatorInvitation::STATUS_REGISTERED) {
            return back()->with('warning', __('Cannot renew token: operator has already completed registration.'));
        }

        if ($invitation->status === AdmOperatorInvitation::STATUS_REJECTED) {
            return back()->with('warning', __('Cannot renew token for a rejected application. Approve the application first.'));
        }

        if (! in_array($invitation->status, [AdmOperatorInvitation::STATUS_INVITATION_SENT, AdmOperatorInvitation::STATUS_EXPIRED], true)) {
            return back()->with('warning', __('Only sent or expired invitations can be renewed. Approve pending applications first.'));
        }

        $countryCode = strtoupper((string) ($invitation->assigned_country_code ?? ''));
        if ($countryCode !== '' && OpsOperatorProfile::where('country_code', $countryCode)->exists()) {
            return back()->with('error', __('Cannot renew token: country :country already has a registered National Operator.', ['country' => $countryCode]));
        }

        $activeOtherInvite = $countryCode !== '' && AdmOperatorInvitation::query()
            ->where('id', '!=', $invitation->id)
            ->where('assigned_country_code', $countryCode)
            ->where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        if ($activeOtherInvite) {
            return back()->with('error', __('Another active onboarding invitation is already open for country :country. Reject it before renewing this token.', ['country' => $countryCode]));
        }

        $registrationUrl = $this->issueInvitation(
            $invitation,
            null,
            'OPERATOR_INTERNATIONAL',
            OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
            $countryCode ?: null
        );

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

        return back()->with('success', __('New onboarding token generated: :url', ['url' => $registrationUrl]));
    }

    /**
     * Issue or renew a 7-day onboarding invitation token and queue the WhatsApp & Email alerts.
     */
    private function issueInvitation(
        AdmOperatorInvitation $invitation,
        ?string $hubId,
        string $roleTier,
        string $scopeLevel = OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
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
        $this->dispatchApprovalEmail($invitation, $registrationUrl, $countryCode);

        return $registrationUrl;
    }

    private function dispatchApprovalEmail(AdmOperatorInvitation $invitation, string $registrationUrl, ?string $countryCode): void
    {
        $email = strtolower(trim((string) $invitation->email));
        $isBlockedDemoDomain = ! app()->environment('testing')
            && (str_ends_with($email, '@example.com') || str_ends_with($email, '@example.org'));

        if ($email === '' || $isBlockedDemoDomain) {
            return;
        }

        try {
            MailSettingsService::apply();
            $subject = __('[FastCargo] National Operator Application Approved');
            $body = __("Hello :name,\n\nYour FastCargo National Operator application for :hub (:country) has been approved.\n\nComplete your account activation within 7 days here:\n:url", [
                'name' => $invitation->name,
                'hub' => $invitation->hub_name,
                'country' => $countryCode ?: '-',
                'url' => $registrationUrl,
            ]);
            Mail::raw($body, function ($message) use ($email, $subject): void {
                $message->to($email)->subject($subject);
            });
        } catch (Throwable $e) {
            Log::warning('Operator approval email dispatch failed.', [
                'invitation_id' => $invitation->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function buildRegistrationUrl(string $token): string
    {
        return rtrim((string) config('app.portal_urls.operator', 'http://operator.fastcargo.local:8080'), '/')."/register/{$token}";
    }
}
