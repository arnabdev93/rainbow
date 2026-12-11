<?php

namespace Database\Seeders;

use App\Models\CallLog;
use App\Models\CrmSetting;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\LeadLogService;
use App\Services\MetaCapiService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Default Users (Super Admin, Managers, Agents)
        $superAdmin = User::updateOrCreate(
            ['email' => 'admin@tpdcrm.com'],
            [
                'user_code' => 'ADM-0001',
                'name' => 'Rainbow Properties Super Admin',
                'phone' => '+971500000001',
                'role' => User::ROLE_SUPER_ADMIN,
                'panel_access' => true,
                'permissions' => [User::PERM_MANAGE_AGENTS, User::PERM_MANAGE_MANAGERS],
                'status' => User::STATUS_ACTIVE,
                'password' => Hash::make('Admin@123'),
            ]
        );

        $manager1 = User::updateOrCreate(
            ['email' => 'omar.manager@tpdcrm.com'],
            [
                'user_code' => 'MGR-0001',
                'name' => 'Omar Al-Mansoori',
                'phone' => '+971501112201',
                'role' => User::ROLE_MANAGER,
                'panel_access' => true,
                'permissions' => [User::PERM_MANAGE_AGENTS],
                'status' => User::STATUS_ACTIVE,
                'password' => Hash::make('Manager@123'),
            ]
        );

        $manager2 = User::updateOrCreate(
            ['email' => 'sarah.manager@tpdcrm.com'],
            [
                'user_code' => 'MGR-0002',
                'name' => 'Sarah Al-Hashimi',
                'phone' => '+971501112202',
                'role' => User::ROLE_MANAGER,
                'panel_access' => true,
                'permissions' => [User::PERM_MANAGE_AGENTS, User::PERM_MANAGE_MANAGERS],
                'status' => User::STATUS_ACTIVE,
                'password' => Hash::make('Manager@123'),
            ]
        );

        $agent1 = User::updateOrCreate(
            ['email' => 'khalid.agent@tpdcrm.com'],
            [
                'user_code' => 'AGT-0001',
                'name' => 'Khalid Rahman',
                'phone' => '+971521001001',
                'role' => User::ROLE_AGENT,
                'manager_id' => $manager1->id,
                'panel_access' => true,
                'status' => User::STATUS_ACTIVE,
                'password' => Hash::make('Agent@123'),
            ]
        );

        $agent2 = User::updateOrCreate(
            ['email' => 'priya.agent@tpdcrm.com'],
            [
                'user_code' => 'AGT-0002',
                'name' => 'Priya Menon',
                'phone' => '+971521001002',
                'role' => User::ROLE_AGENT,
                'manager_id' => $manager1->id,
                'panel_access' => true,
                'status' => User::STATUS_ACTIVE,
                'password' => Hash::make('Agent@123'),
            ]
        );

        $agent3 = User::updateOrCreate(
            ['email' => 'david.agent@tpdcrm.com'],
            [
                'user_code' => 'AGT-0003',
                'name' => 'David Clarke',
                'phone' => '+971521001003',
                'role' => User::ROLE_AGENT,
                'manager_id' => $manager2->id,
                'panel_access' => true,
                'status' => User::STATUS_ACTIVE,
                'password' => Hash::make('Agent@123'),
            ]
        );

        // 2. Default 11 Lead Statuses (SRS 3.5.2 & CFG-FR-15)
        // $statuses = [
        //     ['code' => 'NEW', 'name' => 'NEW', 'type' => 'open', 'color' => '#206bc4', 'dashboard_card' => 'new_leads', 'capi_event' => 'Lead', 'sort_order' => 1, 'is_default' => true, 'is_system' => true, 'description' => 'Newly captured lead awaiting first contact'],
        //     ['code' => 'CONTACTED', 'name' => 'CONTACTED', 'type' => 'open', 'color' => '#4299e1', 'dashboard_card' => 'contacted', 'capi_event' => null, 'sort_order' => 2, 'is_default' => false, 'is_system' => false, 'description' => 'Initial outreach completed'],
        //     ['code' => 'INTERESTED', 'name' => 'INTERESTED', 'type' => 'open', 'color' => '#f59f00', 'dashboard_card' => 'follow_up', 'capi_event' => 'Qualified Lead', 'sort_order' => 3, 'is_default' => false, 'is_system' => false, 'description' => 'Lead expressed interest in property options'],
        //     ['code' => 'NOT_INTERESTED', 'name' => 'NOT INTERESTED', 'type' => 'lost', 'color' => '#626976', 'dashboard_card' => null, 'capi_event' => null, 'sort_order' => 4, 'is_default' => false, 'is_system' => false, 'description' => 'Lead is not interested at this time'],
        //     ['code' => 'QUALIFIED', 'name' => 'QUALIFIED', 'type' => 'open', 'color' => '#ae3ec9', 'dashboard_card' => 'follow_up', 'capi_event' => 'Qualified Lead', 'sort_order' => 5, 'is_default' => false, 'is_system' => false, 'description' => 'Budget, timeline, and requirement verified'],
        //     ['code' => 'SITE_VISIT_SCHEDULED', 'name' => 'SITE VISIT SCHEDULED', 'type' => 'open', 'color' => '#17a2b8', 'dashboard_card' => 'site_visit', 'capi_event' => null, 'sort_order' => 6, 'is_default' => false, 'is_system' => true, 'description' => 'Property site visit scheduled'],
        //     ['code' => 'SITE_VISIT_DONE', 'name' => 'SITE VISIT DONE', 'type' => 'open', 'color' => '#0ca678', 'dashboard_card' => 'site_visit', 'capi_event' => 'Site Visit', 'sort_order' => 7, 'is_default' => false, 'is_system' => true, 'description' => 'Client completed property site visit'],
        //     ['code' => 'SITE_VISIT_CANCELED', 'name' => 'SITE VISIT CANCELED', 'type' => 'open', 'color' => '#f76707', 'dashboard_card' => null, 'capi_event' => null, 'sort_order' => 8, 'is_default' => false, 'is_system' => true, 'description' => 'Scheduled site visit was canceled'],
        //     ['code' => 'NEGOTIATION_LEVEL', 'name' => 'NEGOTIATION LEVEL', 'type' => 'open', 'color' => '#6574cd', 'dashboard_card' => 'follow_up', 'capi_event' => null, 'sort_order' => 9, 'is_default' => false, 'is_system' => false, 'description' => 'Pricing and payment plan negotiation'],
        //     ['code' => 'PROPERTY_BOOKED', 'name' => 'PROPERTY BOOKED', 'type' => 'won', 'color' => '#2fb344', 'dashboard_card' => 'booked', 'capi_event' => 'Booked', 'sort_order' => 10, 'is_default' => false, 'is_system' => true, 'description' => 'Property booked / deal closed won'],
        //     ['code' => 'LOST', 'name' => 'LOST', 'type' => 'lost', 'color' => '#d63939', 'dashboard_card' => null, 'capi_event' => null, 'sort_order' => 11, 'is_default' => false, 'is_system' => false, 'description' => 'Lead closed lost'],
        // ];
        $statuses = [
            ['code' => 'NEW', 'name' => 'NEW', 'type' => 'open', 'color' => '#206bc4', 'dashboard_card' => 'new_leads', 'capi_event' => 'Lead', 'sort_order' => 1, 'is_default' => true, 'is_system' => true, 'description' => 'Newly captured lead awaiting first contact'],
            ['code' => 'CONNECTED', 'name' => 'CONNECTED', 'type' => 'open', 'color' => '#0ca678', 'dashboard_card' => 'contacted', 'capi_event' => null, 'sort_order' => 2, 'is_default' => false, 'is_system' => true, 'description' => 'Call connected'],
            ['code' => 'NOT_CONNECTED', 'name' => 'NOT CONNECTED', 'type' => 'open', 'color' => '#f76707', 'dashboard_card' => null, 'capi_event' => null, 'sort_order' => 3, 'is_default' => false, 'is_system' => true, 'description' => 'Call not connected'],
            ['code' => 'INTERESTED', 'name' => 'INTERESTED', 'type' => 'open', 'color' => '#f59f00', 'dashboard_card' => 'follow_up', 'capi_event' => 'Qualified Lead', 'sort_order' => 4, 'is_default' => false, 'is_system' => true, 'description' => 'Lead is interested'],
            ['code' => 'NOT_INTERESTED', 'name' => 'NOT INTERESTED', 'type' => 'lost', 'color' => '#626976', 'dashboard_card' => null, 'capi_event' => null, 'sort_order' => 5, 'is_default' => false, 'is_system' => true, 'description' => 'Lead is not interested'],
            ['code' => 'PROPERTY_BOOKED', 'name' => 'BOOKED', 'type' => 'won', 'color' => '#2fb344', 'dashboard_card' => 'booked', 'capi_event' => 'Booked', 'sort_order' => 6, 'is_default' => false, 'is_system' => true, 'description' => 'Property booked'],
            ['code' => 'LOST', 'name' => 'DEAL LOST', 'type' => 'lost', 'color' => '#d63939', 'dashboard_card' => null, 'capi_event' => null, 'sort_order' => 7, 'is_default' => false, 'is_system' => true, 'description' => 'Deal lost'],
        ];

        $statusMap = [];
        foreach ($statuses as $s) {
            $statusMap[$s['code']] = LeadStatus::updateOrCreate(
                ['code' => $s['code']],
                array_merge($s, ['is_active' => true, 'created_by' => $superAdmin->id])
            );
        }

        // 3. Default Lead Sources
        $sources = [
            ['name' => 'Meta', 'sort_order' => 1, 'auto_assign_enabled' => true],
            ['name' => 'Facebook', 'sort_order' => 2, 'auto_assign_enabled' => false],
            ['name' => 'Instagram', 'sort_order' => 3, 'auto_assign_enabled' => false],
            ['name' => 'Website', 'sort_order' => 4, 'auto_assign_enabled' => false],
            ['name' => 'Walk-in', 'sort_order' => 5, 'auto_assign_enabled' => false],
            ['name' => 'Referral', 'sort_order' => 6, 'auto_assign_enabled' => false],
            ['name' => 'Property Portal', 'sort_order' => 7, 'auto_assign_enabled' => false],
            ['name' => 'Other', 'sort_order' => 8, 'auto_assign_enabled' => false],
        ];
        $sourceMap = [];
        foreach ($sources as $src) {
            $sourceMap[$src['name']] = LeadSource::updateOrCreate(
                ['name' => $src['name']],
                array_merge($src, ['is_active' => true])
            );
        }

        // 4. Default Projects
        $projects = [
            ['name' => 'TPD Marina Residences', 'location' => 'Dubai Marina'],
            ['name' => 'TPD Creekside Villas', 'location' => 'Dubai Creek Harbour'],
            ['name' => 'TPD Downtown Heights', 'location' => 'Downtown Dubai'],
            ['name' => 'TPD Palm Estates', 'location' => 'Palm Jumeirah'],
            ['name' => 'TPD Business Bay Towers', 'location' => 'Business Bay'],
        ];
        $projectModels = [];
        foreach ($projects as $p) {
            $projectModels[] = Project::updateOrCreate(['name' => $p['name']], array_merge($p, ['is_active' => true]));
        }

        // 5. Default Settings
        CrmSetting::setValue('company_name', 'Rainbow Properties', 'general');
        CrmSetting::setValue('currency', 'AED', 'general');
        CrmSetting::setValue('manager_team_only', '1', 'general');
        CrmSetting::setValue('duplicate_phone_rule', 'flag', 'general');
        CrmSetting::setValue('meta_verify_token', 'tpd_meta_verify_2026', 'meta');
        CrmSetting::setValue('meta_graph_version', 'v21.0', 'meta');
        CrmSetting::setValue('meta_capi_enabled', '1', 'meta');
        CrmSetting::setValue('meta_field_mapping', [
            'client_name' => 'full_name',
            'phone' => 'phone_number',
            'email' => 'email',
            'budget_text' => 'budget',
            'preferred_location' => 'preferred_location',
            'property_type' => 'property_type',
        ], 'meta');

        // 6. Sample Realistic Meta & Direct Property Leads (only if leads table is empty)
        if (Lead::count() === 0) {
            $capi = app(MetaCapiService::class);

            $sampleLeads = [
                [
                    'client_name' => 'Ahmed Al-Farsi',
                    'phone' => '+971504451201',
                    'email' => 'ahmed.farsi@example.com',
                    'source_name' => 'Meta',
                    'budget' => 2450000,
                    'preferred_location' => 'Dubai Marina',
                    'property_type' => 'Apartment',
                    'project_id' => $projectModels[0]->id,
                    'manager_id' => $manager1->id,
                    'agent_id' => $agent1->id,
                    // 'status_code' => 'QUALIFIED',
                    'status_code' => 'INTERESTED',
                    'meta_lead_id' => '982340010001',
                    'campaign_name' => 'TPD Marina 2BR Launch Q4',
                    'ad_set_name' => 'UAE High-Net-Worth Investors',
                    'ad_name' => 'Marina Waterfront Video Ad #1',
                    'form_name' => 'TPD Marina Instant Form',
                    'tags' => ['Hot Lead', 'Cash Buyer'],
                ],
                [
                    'client_name' => 'Elena Petrova',
                    'phone' => '+971504451202',
                    'email' => 'elena.petrova@example.com',
                    'source_name' => 'Meta',
                    'budget' => 5800000,
                    'preferred_location' => 'Dubai Creek Harbour',
                    'property_type' => 'Villa',
                    'project_id' => $projectModels[1]->id,
                    'manager_id' => $manager1->id,
                    'agent_id' => $agent2->id,
                    // 'status_code' => 'SITE_VISIT_DONE',
                    'status_code' => 'INTERESTED',
                    'meta_lead_id' => '982340010002',
                    'campaign_name' => 'TPD Creekside Luxury Villas',
                    'ad_set_name' => 'Europe Expat Buyers',
                    'ad_name' => 'Creekside Sunset Carousel',
                    'form_name' => 'Creekside Villa Brochure Form',
                    'tags' => ['VIP', 'Site Visit Done'],
                ],
                [
                    'client_name' => 'Rajesh Sharma',
                    'phone' => '+971504451203',
                    'email' => 'rajesh.sharma@example.com',
                    'source_name' => 'Meta',
                    'budget' => 1850000,
                    'preferred_location' => 'Business Bay',
                    'property_type' => 'Apartment',
                    'project_id' => $projectModels[4]->id,
                    'manager_id' => $manager2->id,
                    'agent_id' => $agent3->id,
                    'status_code' => 'PROPERTY_BOOKED',
                    'meta_lead_id' => '982340010003',
                    'campaign_name' => 'TPD Business Bay ROI 8%',
                    'ad_set_name' => 'Dubai Investors 30-55',
                    'ad_name' => 'High Yield Studio & 1BR Ad',
                    'form_name' => 'Business Bay ROI Form',
                    'tags' => ['Booked', 'Investor'],
                ],
                [
                    'client_name' => 'Fatima Al-Suwaidi',
                    'phone' => '+971504451204',
                    'email' => 'fatima.suwaidi@example.com',
                    'source_name' => 'Meta',
                    'budget' => 3200000,
                    'preferred_location' => 'Downtown Dubai',
                    'property_type' => 'Apartment',
                    'project_id' => $projectModels[2]->id,
                    'manager_id' => $manager1->id,
                    'agent_id' => $agent1->id,
                    'status_code' => 'NEW',
                    'meta_lead_id' => '982340010004',
                    'campaign_name' => 'TPD Downtown Heights Launch',
                    'ad_set_name' => 'UAE Nationals & Residents',
                    'ad_name' => 'Burj View Penthouse Reel',
                    'form_name' => 'Downtown Heights VIP Form',
                    'tags' => ['New Meta'],
                ],
                [
                    'client_name' => 'Marcus Weber',
                    'phone' => '+971504451205',
                    'email' => 'marcus.weber@example.com',
                    'source_name' => 'Meta',
                    'budget' => 7500000,
                    'preferred_location' => 'Palm Jumeirah',
                    'property_type' => 'Penthouse',
                    'project_id' => $projectModels[3]->id,
                    'manager_id' => null,
                    'agent_id' => null,
                    'status_code' => 'NEW',
                    'meta_lead_id' => '982340010005',
                    'campaign_name' => 'TPD Palm Estates Ultra-Luxury',
                    'ad_set_name' => 'DACH Region Investors',
                    'ad_name' => 'Palm Beachfront Static Ad',
                    'form_name' => 'Palm Private Viewing Form',
                    'tags' => ['Unassigned', 'Ultra-Luxury'],
                ],
                [
                    'client_name' => 'Nadia Haddad',
                    'phone' => '+971504451206',
                    'email' => 'nadia.haddad@example.com',
                    'source_name' => 'Referral',
                    'budget' => 1950000,
                    'preferred_location' => 'Dubai Marina',
                    'property_type' => 'Apartment',
                    'project_id' => $projectModels[0]->id,
                    'manager_id' => $manager1->id,
                    'agent_id' => $agent2->id,
                    // 'status_code' => 'CONTACTED',
                    'status_code' => 'CONNECTED',
                    'meta_lead_id' => null,
                    'campaign_name' => null,
                    'ad_set_name' => null,
                    'ad_name' => null,
                    'form_name' => null,
                    'tags' => ['Referral'],
                ],
            ];

            foreach ($sampleLeads as $idx => $item) {
                $statusModel = $statusMap[$item['status_code']];
                $lead = Lead::create([
                    'lead_code' => Lead::generateCode(),
                    'client_name' => $item['client_name'],
                    'phone' => $item['phone'],
                    'email' => $item['email'],
                    'lead_source_id' => $sourceMap[$item['source_name']]->id,
                    'source_name' => $item['source_name'],
                    'budget' => $item['budget'],
                    'preferred_location' => $item['preferred_location'],
                    'property_type' => $item['property_type'],
                    'project_id' => $item['project_id'],
                    'manager_id' => $item['manager_id'],
                    'agent_id' => $item['agent_id'],
                    'lead_status_id' => $statusModel->id,
                    'tags' => $item['tags'],
                    'meta_lead_id' => $item['meta_lead_id'],
                    'campaign_name' => $item['campaign_name'],
                    'ad_set_name' => $item['ad_set_name'],
                    'ad_name' => $item['ad_name'],
                    'form_name' => $item['form_name'],
                    'form_answers' => $item['meta_lead_id'] ? [
                        'full_name' => $item['client_name'],
                        'phone_number' => $item['phone'],
                        'budget' => 'AED ' . number_format($item['budget']),
                        'preferred_location' => $item['preferred_location'],
                        'property_type' => $item['property_type'],
                        'timeline' => 'Within 3 months',
                    ] : null,
                    'assigned_at' => $item['agent_id'] ? now()->subHours(4 - min($idx, 3)) : null,
                    // 'first_response_at' => in_array($item['status_code'], ['CONTACTED', 'QUALIFIED', 'SITE_VISIT_DONE', 'PROPERTY_BOOKED'], true) ? now()->subHours(3) : null,
                    'first_response_at' => in_array($item['status_code'], ['CONNECTED', 'INTERESTED', 'PROPERTY_BOOKED'], true) ? now()->subHours(3) : null,
                    'created_by' => $superAdmin->id,
                ]);

                LeadLogService::record(
                    $lead,
                    $item['meta_lead_id'] ? 'meta_captured' : 'created',
                    null,
                    $statusModel->name,
                    $item['meta_lead_id'] ? "Auto-captured from Meta campaign '{$item['campaign_name']}'" : 'Created manually',
                    $superAdmin
                );

                if ($item['meta_lead_id'] && $statusModel->capi_event) {
                    $capi->sendForStatus($lead, $statusModel, $superAdmin);
                }

                if ($item['agent_id'] && $item['status_code'] !== 'NEW') {
                    CallLog::create([
                        'lead_id' => $lead->id,
                        'agent_id' => $item['agent_id'],
                        'call_time' => now()->subHours(2),
                        'logged_at' => now()->subHours(2),
                        'duration_seconds' => 240,
                        'outcome' => 'connected',
                        'note' => 'Discussed payment plan and floor plans.',
                        'provider' => 'phone',
                    ]);
                }

                // if ($item['status_code'] === 'QUALIFIED') {
                if ($item['status_code'] === 'INTERESTED') {
                    FollowUp::create([
                        'lead_id' => $lead->id,
                        'agent_id' => $item['agent_id'],
                        'created_by' => $item['agent_id'],
                        'due_at' => now()->addHours(2),
                        'status' => FollowUp::STATUS_OPEN,
                        'note' => 'Share updated Marina 2BR availability sheet',
                    ]);
                }

                // if ($item['status_code'] === 'SITE_VISIT_DONE') {
                if ($item['client_name'] === 'Elena Petrova') {
                    SiteVisit::create([
                        'lead_id' => $lead->id,
                        'project_id' => $item['project_id'],
                        'agent_id' => $item['agent_id'],
                        'scheduled_at' => now()->subDay(),
                        'status' => SiteVisit::STATUS_DONE,
                        'notes' => 'Client loved the waterfront villa view.',
                        'created_by' => $item['agent_id'],
                    ]);
                }
            }
        }
    }
}
