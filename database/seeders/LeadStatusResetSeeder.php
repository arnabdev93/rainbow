<?php

namespace Database\Seeders;

use App\Models\LeadStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LeadStatusResetSeeder extends Seeder
{
    public function run(): void
    {
        // code => [name, type, color, dashboard_card, capi_event]
        $statuses = [
            'NEW'             => ['NEW', 'open', '#206bc4', 'new_leads', 'Lead'],
            'CONNECTED'       => ['CONNECTED', 'open', '#0ca678', 'contacted', null],
            'NOT_CONNECTED'   => ['NOT CONNECTED', 'open', '#f76707', null, null],
            'INTERESTED'      => ['INTERESTED', 'open', '#f59f00', 'follow_up', 'Qualified Lead'],
            'NOT_INTERESTED'  => ['NOT INTERESTED', 'lost', '#626976', null, null],
            'PROPERTY_BOOKED' => ['BOOKED', 'won', '#2fb344', 'booked', 'Booked'],
            'LOST'            => ['DEAL LOST', 'lost', '#d63939', null, null],
        ];

        DB::transaction(function () use ($statuses) {
            $order = 1;

            foreach ($statuses as $code => [$name, $type, $color, $card, $capi]) {
                LeadStatus::updateOrCreate(['code' => $code], [
                    'name' => $name,
                    'type' => $type,
                    'color' => $color,
                    'dashboard_card' => $card,
                    'capi_event' => $capi,
                    'sort_order' => $order++,
                    'is_default' => $code === 'NEW',
                    'is_system' => true,
                    'is_active' => true,
                    'created_by' => 1,
                ]);
            }

            $map = [
                'CONTACTED' => 'CONNECTED',
                'QUALIFIED' => 'INTERESTED',
                'MEETING_SCHEDULED' => 'INTERESTED',
                'MEETING_DONE' => 'INTERESTED',
                'MEETING_CANCELED' => 'INTERESTED',
                'NEGOTIATION_LEVEL' => 'INTERESTED',
            ];

            foreach ($map as $old => $new) {
                DB::table('leads')
                    ->where('lead_status_id', LeadStatus::byCode($old)?->id)
                    ->update(['lead_status_id' => LeadStatus::byCode($new)->id]);
            }

            LeadStatus::whereNotIn('code', array_keys($statuses))->delete();
        });
    }
}
