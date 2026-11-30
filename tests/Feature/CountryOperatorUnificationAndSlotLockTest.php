<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\HubShiftHandover;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CountryOperatorUnificationAndSlotLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_seeder_produces_strictly_ten_country_operators_with_zero_pjh_or_head_operator(): void
    {
        $profiles = OpsOperatorProfile::with('user')->get();
        $this->assertCount(10, $profiles);
        $this->assertNull(User::where('email', 'operator@fastcargo.com')->first());
        $this->assertNull(User::where('email', 'hub.id@fastcargo.com')->first());

        foreach ($profiles as $profile) {
            $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $profile->scope_level);
            $this->assertNull($profile->assigned_hub_id);
        }
    }

    public function test_landing_blocks_already_registered_country_even_if_suspended_until_admin_deletes_permanently(): void
    {
        Queue::fake();
        Storage::fake('local');

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $idOpUser = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $idProfile = $idOpUser->operatorProfile;
        $booking = OpsCargoBooking::firstOrFail();

        // Attach historical records owned by the Indonesia operator before permanent delete.
        $incident = OpsIncidentEscalation::create([
            'id' => Str::uuid()->toString(),
            'incident_ticket_no' => 'ESC-HIST-001',
            'cargo_booking_id' => $booking->id,
            'reporter_operator_id' => $idProfile->id,
            'incident_type' => 'FIELD_COST',
            'requested_amount' => 150000,
            'approval_status' => 'PENDING_REVIEW',
            'admin_notes' => 'Historical port fee',
        ]);

        $photo = CargoInspectionPhoto::create([
            'id' => Str::uuid()->toString(),
            'cargo_booking_id' => $booking->id,
            'uploaded_by' => $idOpUser->id,
            'stage' => CargoInspectionPhoto::STAGE_RECEIVE_HUB,
            'storage_path' => 'cargo_photos/test-history.webp',
            'mime_type' => 'image/webp',
            'size_bytes' => 1024,
            'caption' => 'Intact seal before delete',
        ]);

        $handover = HubShiftHandover::create([
            'id' => Str::uuid()->toString(),
            'hub_id' => 'IDJKT',
            'user_id' => $idOpUser->id,
            'shift_ended_at' => now(),
            'pending_legs_count' => 1,
            'open_manifests_count' => 1,
            'customs_hold_count' => 0,
            'handover_notes' => 'Historical shift handover',
        ]);

        $leg = OpsShipmentLeg::where('cargo_booking_id', $booking->id)->first()
            ?? OpsShipmentLeg::create([
                'id' => Str::uuid()->toString(),
                'cargo_booking_id' => $booking->id,
                'sequence_order' => 1,
                'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
                'from_hub_id' => 'IDJKT',
                'to_hub_id' => 'IDJKT',
                'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
                'assigned_operator_id' => $idProfile->id,
                'leg_fee_idr' => 250000,
                'status' => OpsShipmentLeg::STATUS_COMPLETED,
            ]);

        $payout = AdmLegPayout::create([
            'id' => Str::uuid()->toString(),
            'cargo_booking_id' => $booking->id,
            'shipment_leg_id' => $leg->id,
            'operator_profile_id' => $idProfile->id,
            'payout_amount_idr' => 250000,
            'settled_at' => now(),
        ]);

        // 1. Registered country (ID) is blocked from re-applying on Landing Page.
        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://fastcargo.local/apply/operator', [
                'name' => 'Duplicate Applicant',
                'email' => 'dup.id@example.test',
                'phone' => '+628123456789',
                'hub_name' => 'PT Duplikat Nusantara',
                'city' => 'Jakarta, Indonesia',
                'country_code' => 'ID',
            ])
            ->assertSessionHasErrors('city');

        // 2. Even when suspended, country slot remains locked.
        $idOpUser->update(['status' => 'SUSPENDED']);
        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://fastcargo.local/apply/operator', [
                'name' => 'Duplicate Applicant 2',
                'email' => 'dup2.id@example.test',
                'phone' => '+628123456780',
                'hub_name' => 'PT Duplikat 2',
                'city' => 'Surabaya, Indonesia',
                'country_code' => 'ID',
            ])
            ->assertSessionHasErrors('city');

        // 3. Admin cannot direct-invite (POST /invitations removed).
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/invitations', [
                'name' => 'Direct Invite Blocked',
                'email' => 'direct@example.test',
                'phone' => '+819012345678',
                'assigned_country_code' => 'JP',
            ])
            ->assertStatus(405);

        // 4. Admin cannot delete non-operator (customer/admin) via permanent delete endpoint.
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->delete("http://admin.fastcargo.local/users/{$customer->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $customer->id]);

        $deleteUrl = "http://admin.fastcargo.local/users/{$idOpUser->id}";
        $this->delete($deleteUrl)->assertSessionHas('error', __('Cannot delete operator while undisbursed payouts exist. Disburse or settle pending payouts first.'));
        $this->assertModelExists($idOpUser);
        $payout->update(['disbursed_at' => now()]);

        $leg->update(['status' => OpsShipmentLeg::STATUS_ASSIGNED]);
        $this->delete($deleteUrl)->assertSessionHas('error', __('Cannot delete operator while active shipment legs remain in country :country.', ['country' => 'ID']));
        $this->assertModelExists($idOpUser);
        $leg->update(['status' => OpsShipmentLeg::STATUS_COMPLETED]);

        // 5. Admin permanently deletes Indonesia operator account.
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->delete($deleteUrl)
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        // Account & profile are permanently removed.
        $this->assertDatabaseMissing('users', ['id' => $idOpUser->id]);
        $this->assertDatabaseMissing('ops_operator_profiles', ['id' => $idProfile->id]);

        // Historical operational records are preserved with NULL operator references + immutable audit snapshot.
        $this->assertDatabaseHas('ops_cargo_bookings', ['id' => $booking->id, 'assigned_operator_id' => null]);
        $this->assertDatabaseHas('ops_incident_escalations', ['id' => $incident->id, 'reporter_operator_id' => null]);
        $this->assertDatabaseHas('cargo_inspection_photos', ['id' => $photo->id, 'uploaded_by' => null]);
        $this->assertDatabaseHas('hub_shift_handovers', ['id' => $handover->id, 'user_id' => null]);
        $this->assertDatabaseHas('adm_leg_payouts', ['id' => $payout->id, 'operator_profile_id' => null]);
        $this->assertTrue(OpsTrackingEvent::where('cargo_booking_id', $booking->id)->exists());
        $this->assertTrue(
            DB::table('adm_immutable_audit_trails')
                ->where('action', 'OPERATOR_DELETED')
                ->where('target_id', (string) $idOpUser->id)
                ->exists()
        );

        // 6. Now Indonesia can apply again via Landing Page, Admin approves, and replacement completes onboarding.
        Auth::guard('admin')->logout();
        $this->flushSession();

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://fastcargo.local/apply/operator', [
                'name' => 'New Indonesia Desk',
                'email' => 'new.id@example.test',
                'phone' => '+6281299988877',
                'hub_name' => 'PT Nusantara Baru',
                'city' => 'Jakarta, Indonesia',
                'country_code' => 'ID',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $invitation = AdmOperatorInvitation::where('email', 'new.id@example.test')->firstOrFail();
        $this->assertSame('ID', $invitation->assigned_country_code);
        $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $invitation->assigned_scope_level);

        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/invitations/{$invitation->id}/approve", [
                'assigned_country_code' => 'ID',
            ])
            ->assertSessionHas('success');

        $invitation->refresh();
        $this->assertSame(AdmOperatorInvitation::STATUS_INVITATION_SENT, $invitation->status);

        // While INVITATION_SENT is active for ID, another applicant for ID is blocked on Landing Page.
        Auth::guard('admin')->logout();
        $this->flushSession();

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://fastcargo.local/apply/operator', [
                'name' => 'Competing ID Applicant',
                'email' => 'competing.id@example.test',
                'phone' => '+6281211112222',
                'hub_name' => 'PT Competing',
                'city' => 'Bandung, Indonesia',
                'country_code' => 'ID',
            ])
            ->assertSessionHasErrors('city');

        // Replacement completes onboarding -> lands on unified /dashboard as COUNTRY_OPERATOR.
        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/register/{$invitation->invitation_token}", [
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
                'nik' => '3171010101010001',
                'ktp_file' => UploadedFile::fake()->image('ktp.png'),
                'bank_name' => 'Mandiri',
                'bank_account_number' => '1234567890',
                'bank_account_name' => 'New Indonesia Desk',
            ])
            ->assertRedirect(route('operator.dashboard'));

        $newUser = User::where('email', 'new.id@example.test')->firstOrFail();
        $this->assertSame('ID', $newUser->operatorProfile->country_code);
        $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $newUser->operatorProfile->scope_level);
        $this->assertNull($newUser->operatorProfile->assigned_hub_id);
    }

    public function test_unified_country_operator_accesses_all_operational_modules_and_stays_country_isolated(): void
    {
        $idOp = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $thOp = User::where('email', 'operator.th@fastcargo.com')->firstOrFail();
        $booking = OpsCargoBooking::whereHas('invoices', fn ($q) => $q->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED))->firstOrFail();

        foreach (['/dashboard', '/bookings', '/manifests', '/maps/routes', '/maps/hubs', '/tracking', '/fleet', '/incidents', '/earnings', '/profile'] as $path) {
            $this->actingAs($idOp, 'operator')
                ->get("http://operator.fastcargo.local{$path}")
                ->assertOk();
        }

        // Compatibility redirect from legacy /country/* paths.
        $this->actingAs($idOp, 'operator')
            ->get('http://operator.fastcargo.local/country/dashboard')
            ->assertRedirect(route('operator.dashboard'));

        // Legacy fallback route is removed.
        $this->actingAs($idOp, 'operator')
            ->get('http://operator.fastcargo.local/country/fallback')
            ->assertStatus(404);

        // ID operator can inspect ID->SG booking, TH operator cannot (strict country isolation).
        $this->actingAs($idOp, 'operator')
            ->get("http://operator.fastcargo.local/bookings/{$booking->id}")
            ->assertOk();

        $this->actingAs($thOp, 'operator')
            ->get("http://operator.fastcargo.local/bookings/{$booking->id}")
            ->assertStatus(404);
    }

    public function test_public_and_portal_pages_display_world_branding_without_asean(): void
    {
        $landing = $this->get('http://fastcargo.local/')->assertOk();
        $landing->assertSee('World');
        $landing->assertDontSee('ASEAN');

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/dashboard')
            ->assertOk()
            ->assertDontSee('ASEAN');

        $idOp = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $this->actingAs($idOp, 'operator')
            ->get('http://operator.fastcargo.local/fleet')
            ->assertOk()
            ->assertSee('World Fleet Map')
            ->assertDontSee('ASEAN');
    }
}
