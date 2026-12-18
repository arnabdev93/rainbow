<?php

namespace Tests\Feature;

use App\Models\AdSet;
use App\Models\CrmSetting;
use App\Models\Lead;
use App\Models\User;
use App\Services\AdSetService;
use App\Services\MetaLeadService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdSetRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function webhook(string $leadgenId, string $phone, array $extra = []): array
    {
        return [
            'entry' => [[
                'changes' => [[
                    'field' => 'leadgen',
                    'value' => array_merge([
                        'leadgen_id' => $leadgenId,
                        'form_id' => '',
                        'field_data' => [
                            ['name' => 'full_name', 'values' => ['Test Lead ' . $leadgenId]],
                            ['name' => 'phone_number', 'values' => [$phone]],
                        ],
                    ], $extra),
                ]],
            ]],
        ];
    }

    public function test_lead_from_assigned_ad_set_goes_to_ad_set_manager_and_their_agent(): void
    {
        $manager = User::where('email', 'sarah.manager@tpdcrm.com')->firstOrFail();
        $adSet = AdSet::create(['name' => 'Dubai Investors', 'meta_adset_id' => '555', 'manager_id' => $manager->id]);

        $leads = app(MetaLeadService::class)->processWebhookPayload(
            $this->webhook('L1', '+971555000001', ['adset_id' => '555', 'adset_name' => 'Dubai Investors', 'campaign_name' => 'C1'])
        );

        $lead = $leads[0]->fresh();
        $this->assertSame($manager->id, $lead->manager_id);
        $this->assertSame($adSet->id, $lead->ad_set_id);
        $this->assertSame('555', $lead->meta_adset_id);
        // Round robin picks one of Sarah's own agents
        $this->assertNotNull($lead->agent_id);
        $this->assertSame($manager->id, $lead->agent->manager_id);
    }

    public function test_unknown_ad_set_is_auto_created_unassigned_and_then_routes_after_assignment(): void
    {
        $service = app(MetaLeadService::class);

        $first = $service->processWebhookPayload($this->webhook('L2', '+971555000002', ['adset_id' => '777', 'adset_name' => 'New Ad Set']))[0]->fresh();
        $adSet = AdSet::where('meta_adset_id', '777')->firstOrFail();
        $this->assertSame('New Ad Set', $adSet->name);
        $this->assertSame(AdSet::SOURCE_AUTO, $adSet->source);
        $this->assertNull($adSet->manager_id);
        $this->assertSame($adSet->id, $first->ad_set_id);

        $omar = User::where('email', 'omar.manager@tpdcrm.com')->firstOrFail();
        $adSet->update(['manager_id' => $omar->id]);

        $second = $service->processWebhookPayload($this->webhook('L3', '+971555000003', ['adset_id' => '777', 'adset_name' => 'New Ad Set']))[0]->fresh();
        $this->assertSame($omar->id, $second->manager_id);
    }

    public function test_manual_ad_set_matches_by_name_and_gets_linked_to_meta_id(): void
    {
        $omar = User::where('email', 'omar.manager@tpdcrm.com')->firstOrFail();
        $adSet = AdSet::create(['name' => 'Manual Set', 'manager_id' => $omar->id, 'source' => 'manual']);

        $lead = app(MetaLeadService::class)->processWebhookPayload(
            $this->webhook('L4', '+971555000004', ['adset_id' => '999', 'adset_name' => 'manual set'])
        )[0]->fresh();

        $this->assertSame($adSet->id, $lead->ad_set_id);
        $this->assertSame($omar->id, $lead->manager_id);
        $this->assertSame('999', $adSet->fresh()->meta_adset_id);
        $this->assertSame(1, AdSet::count()); // matched the manual one, no duplicate created
    }

    public function test_blocked_manager_or_disabled_auto_assign_does_not_route(): void
    {
        $blocked = User::where('email', 'omar.manager@tpdcrm.com')->firstOrFail();
        $blocked->update(['status' => User::STATUS_BLOCKED]);
        AdSet::create(['name' => 'Blocked Mgr Set', 'meta_adset_id' => '1', 'manager_id' => $blocked->id]);

        $lead = app(MetaLeadService::class)->processWebhookPayload($this->webhook('L5', '+971555000005', ['adset_id' => '1', 'adset_name' => 'Blocked Mgr Set']))[0]->fresh();
        $this->assertNotSame($blocked->id, $lead->manager_id);

        $sarah = User::where('email', 'sarah.manager@tpdcrm.com')->firstOrFail();
        AdSet::create(['name' => 'Off Set', 'meta_adset_id' => '2', 'manager_id' => $sarah->id, 'is_auto_assign_enabled' => false]);
        $lead2 = app(MetaLeadService::class)->processWebhookPayload($this->webhook('L6', '+971555000006', ['adset_id' => '2', 'adset_name' => 'Off Set']))[0]->fresh();
        $this->assertNotSame($sarah->id, $lead2->manager_id);
    }

    public function test_admin_crud_and_assign_with_apply_to_existing(): void
    {
        $admin = User::where('email', 'admin@tpdcrm.com')->firstOrFail();
        $sarah = User::where('email', 'sarah.manager@tpdcrm.com')->firstOrFail();

        $this->actingAs($admin)->get('/adsets')->assertOk();
        $this->actingAs($admin)->get('/adsets/create')->assertOk();

        // an old, unassigned lead that carries the ad set name
        $status = \App\Models\LeadStatus::defaultStatus();
        $old = Lead::create([
            'lead_code' => Lead::generateCode(), 'client_name' => 'Old', 'phone' => '+971500009999', 'source_name' => 'Meta',
            'lead_status_id' => $status->id, 'ad_set_name' => 'Retro Set',
        ]);

        $this->actingAs($admin)->post('/adsets', [
            'name' => 'Retro Set', 'status' => 'ACTIVE', 'manager_id' => $sarah->id, 'is_auto_assign_enabled' => 1, 'apply_to_existing' => 1,
        ])->assertRedirect('/adsets');

        $adSet = AdSet::where('name', 'Retro Set')->firstOrFail();
        $this->assertSame($adSet->id, $old->fresh()->ad_set_id);
        $this->assertSame($sarah->id, $old->fresh()->manager_id);

        $this->actingAs($admin)->get("/adsets/{$adSet->id}/edit")->assertOk();
        $omar = User::where('email', 'omar.manager@tpdcrm.com')->firstOrFail();
        $this->actingAs($admin)->post("/adsets/{$adSet->id}/assign", ['manager_id' => $omar->id])->assertRedirect();
        $this->assertSame($omar->id, $adSet->fresh()->manager_id);

        // agents cannot be assigned as ad set managers
        $agent = User::where('email', 'khalid.agent@tpdcrm.com')->firstOrFail();
        $this->actingAs($admin)->post("/adsets/{$adSet->id}/assign", ['manager_id' => $agent->id])->assertSessionHasErrors('manager_id');

        $this->actingAs($admin)->put("/adsets/{$adSet->id}", ['name' => 'Retro Renamed', 'status' => 'PAUSED', 'manager_id' => $omar->id])->assertRedirect('/adsets');
        $this->assertSame('Retro Renamed', $adSet->fresh()->name);

        $this->actingAs($admin)->delete("/adsets/{$adSet->id}")->assertRedirect('/adsets');
        $this->assertNull(AdSet::find($adSet->id));
        $this->assertNotNull($old->fresh()); // leads survive
        $this->assertNull($old->fresh()->ad_set_id);

        // non-admins are blocked
        $this->actingAs($sarah)->get('/adsets')->assertForbidden();
    }

    public function test_sync_from_meta_creates_updates_and_keeps_manager(): void
    {
        CrmSetting::setValue('meta_oauth_user_token', 'tok', 'meta');
        CrmSetting::setValue('meta_ad_account_id', 'act_1', 'meta');

        $sarah = User::where('email', 'sarah.manager@tpdcrm.com')->firstOrFail();
        AdSet::create(['name' => 'Old Name', 'meta_adset_id' => '10', 'manager_id' => $sarah->id]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['data' => [
                ['id' => '10', 'name' => 'Renamed In Meta', 'effective_status' => 'PAUSED', 'campaign_id' => 'c1', 'campaign' => ['name' => 'Camp 1']],
                ['id' => '11', 'name' => 'Brand New', 'status' => 'ACTIVE', 'campaign_id' => 'c1', 'campaign' => ['name' => 'Camp 1']],
            ]]),
        ]);

        $r = app(AdSetService::class)->syncFromMeta();

        $this->assertSame(['created' => 1, 'updated' => 1, 'total' => 2], $r);
        $a = AdSet::where('meta_adset_id', '10')->first();
        $this->assertSame('Renamed In Meta', $a->name);
        $this->assertSame('PAUSED', $a->status);
        $this->assertSame($sarah->id, $a->manager_id); // CRM-side manager preserved
        $this->assertSame('Camp 1', AdSet::where('meta_adset_id', '11')->value('campaign_name'));
    }
}
