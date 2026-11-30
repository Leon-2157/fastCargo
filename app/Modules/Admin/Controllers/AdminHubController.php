<?php

namespace App\Modules\Admin\Controllers;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminHubController extends Controller
{
    public function __construct(private readonly CorridorCacheService $cache) {}

    public function approve(Request $request, string $hubId): RedirectResponse
    {
        return DB::transaction(function () use ($request, $hubId): RedirectResponse {
            $hub = Port::with('proposedBy')->lockForUpdate()->findOrFail($hubId);

            if ($hub->approval_status !== Port::APPROVAL_PENDING) {
                return back()->with('warning', __('Only pending hub proposals can be approved.'));
            }

            $before = [
                'approval_status' => $hub->approval_status,
                'is_active' => $hub->is_active,
            ];

            $hub->update([
                'approval_status' => Port::APPROVAL_APPROVED,
                'is_active' => true,
                'approved_by_user_id' => Auth::guard('admin')->id(),
            ]);

            AuditLogService::record(
                'HUB_APPROVED',
                'ports',
                $hub->id,
                $before,
                ['approval_status' => Port::APPROVAL_APPROVED, 'is_active' => true],
                $request
            );

            DB::afterCommit(function () use ($hub): void {
                $this->cache->forgetAll();
                $this->notifyOperators(
                    $hub,
                    'HUB_APPROVED',
                    'Hub proposal approved',
                    'Your proposed hub [:id] :name is now active.',
                    ['id' => $hub->id, 'name' => $hub->name]
                );
            });

            return back()->with('success', __('Hub [:id] :name approved and activated.', ['id' => $hub->id, 'name' => $hub->name]));
        }, 3);
    }

    public function reject(Request $request, string $hubId): RedirectResponse
    {
        $request->merge(['_rejected_hub' => $hubId]);
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $reason = trim($validated['rejection_reason']);

        return DB::transaction(function () use ($request, $hubId, $reason): RedirectResponse {
            $hub = Port::with('proposedBy')->lockForUpdate()->findOrFail($hubId);

            if ($hub->approval_status !== Port::APPROVAL_PENDING) {
                return back()->with('warning', __('Only pending hub proposals can be rejected.'));
            }

            $before = [
                'approval_status' => $hub->approval_status,
                'is_active' => $hub->is_active,
            ];

            $hub->update([
                'approval_status' => Port::APPROVAL_REJECTED,
                'is_active' => false,
                'approved_by_user_id' => Auth::guard('admin')->id(),
            ]);

            AuditLogService::record(
                'HUB_REJECTED',
                'ports',
                $hub->id,
                $before,
                [
                    'approval_status' => Port::APPROVAL_REJECTED,
                    'is_active' => false,
                    'rejection_reason' => $reason,
                ],
                $request
            );

            DB::afterCommit(function () use ($hub, $reason): void {
                $this->cache->forgetAll();
                $this->notifyOperators(
                    $hub,
                    'HUB_REJECTED',
                    'Hub proposal rejected',
                    'Hub proposal [:id] :name was rejected: :reason',
                    ['id' => $hub->id, 'name' => $hub->name, 'reason' => $reason]
                );
            });

            return back()->with('warning', __('Hub proposal [:id] :name rejected.', ['id' => $hub->id, 'name' => $hub->name]));
        }, 3);
    }

    public function toggleActive(Request $request, string $hubId): RedirectResponse
    {
        return DB::transaction(function () use ($request, $hubId): RedirectResponse {
            $hub = Port::lockForUpdate()->findOrFail($hubId);

            if ($hub->approval_status !== Port::APPROVAL_APPROVED) {
                return back()->with('error', __('Only approved hubs can be activated or deactivated.'));
            }

            if ($hub->is_active && ($reason = $hub->deactivationBlockReason()) !== null) {
                return back()->with('error', __($reason));
            }

            $before = ['is_active' => $hub->is_active];
            $nextActive = ! $hub->is_active;

            $hub->update(['is_active' => $nextActive]);

            AuditLogService::record(
                'HUB_STATUS_TOGGLED',
                'ports',
                $hub->id,
                $before,
                ['is_active' => $nextActive],
                $request
            );

            DB::afterCommit(fn () => $this->cache->forgetAll());

            return back()->with('success', __($nextActive ? 'Hub [:id] :name activated.' : 'Hub [:id] :name deactivated.', [
                'id' => $hub->id,
                'name' => $hub->name,
            ]));
        }, 3);
    }

    /**
     * @param  array<string, string>  $params
     */
    private function notifyOperators(Port $hub, string $status, string $titleKey, string $messageKey, array $params): void
    {
        $recipients = collect();
        if ($hub->proposedBy instanceof User && $hub->proposedBy->status === 'ACTIVE') {
            $recipients->push($hub->proposedBy);
        }

        $countryCode = strtoupper((string) $hub->country_code);
        if ($countryCode !== '') {
            OpsOperatorProfile::with('user')
                ->where('country_code', $countryCode)
                ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
                ->get()
                ->each(function (OpsOperatorProfile $profile) use ($recipients): void {
                    if ($profile->user instanceof User) {
                        $recipients->push($profile->user);
                    }
                });
        }

        $recipients->unique('id')->each(function (User $recipient) use ($hub, $status, $titleKey, $messageKey, $params): void {
            try {
                $localizedTitle = __($titleKey, [], $recipient->locale);
                $localizedMessage = __($messageKey, $params, $recipient->locale);

                $recipient->notify(new ShipmentStatusNotification(
                    '',
                    $status,
                    $localizedTitle,
                    $localizedMessage,
                    route('operator.maps.hubs', [], false)
                ));

                if ($recipient->notificationChannelEnabled('whatsapp')
                    && is_string($recipient->phone)
                    && trim($recipient->phone) !== '') {
                    $normalizedPhone = WaGatewayClient::normalizePhone($recipient->phone);
                    if (strlen($normalizedPhone) >= 8) {
                        $waMessage = "*[FastCargo {$localizedTitle}]*\n{$localizedMessage}";
                        SendWhatsAppNotification::dispatch(
                            $normalizedPhone,
                            $waMessage,
                            strtolower($status)
                        );
                    }
                }
            } catch (Throwable $error) {
                Log::warning('Operator hub decision notification failed.', [
                    'hub_id' => $hub->id,
                    'user_id' => $recipient->id,
                    'error' => $error->getMessage(),
                ]);
            }
        });
    }
}
