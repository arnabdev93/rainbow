<?php

namespace App\Console\Commands;

use App\Helpers\FirebasePushHelper;
use App\Models\FollowUp;
use Illuminate\Console\Command;
use App\Models\SiteVisit;

class SendFollowUpReminders extends Command
{
    protected $signature = 'followups:remind';
    protected $description = 'Send a push reminder 1 hour before the follow-up.';

    public function handle(FirebasePushHelper $push): int
    {
        $followUps = FollowUp::with(['lead.agent'])
        // $followUps = FollowUp::with(['lead', 'agent'])// jodi manager login koreu follow up notification peta chai
            ->where('status', FollowUp::STATUS_OPEN)
            ->whereNull('reminder_sent_at')
            ->where('due_at', '>', now())
            ->where('due_at', '<=', now()->addHour())
            ->get();

        foreach ($followUps as $followUp) {
            $time = $followUp->due_at->timezone(config('app.display_timezone'))->format('h:i A');

            $sent = $push->send(
                $followUp->lead?->agent?->device_push_token,
                // $followUp->agent?->device_push_token,// jodi manager login koreu follow up notification peta chai
                '⏰ Upcoming Follow-up',
                "Follow up with {$followUp->lead?->client_name} at {$time}" . ($followUp->note ? "\n{$followUp->note}" : ''),
                ['type' => 'follow_up', 'lead_id' => $followUp->lead_id, 'follow_up_id' => $followUp->id]
            );

            if ($sent) {
                $followUp->forceFill(['reminder_sent_at' => now()])->save();
            }
        }
        $visits = SiteVisit::with(['lead', 'agent'])
            ->where('status', SiteVisit::STATUS_SCHEDULED)
            ->whereNull('reminder_sent_at')
            ->where('scheduled_at', '>', now())
            ->where('scheduled_at', '<=', now()->addHour())
            ->get();

        foreach ($visits as $visit) {
            $time = $visit->scheduled_at->timezone(config('app.display_timezone'))->format('h:i A');

            $sent = $push->send(
                $visit->agent?->device_push_token,
                '📅 Upcoming Meeting',
                "Meeting with {$visit->lead?->client_name} at {$time}" . ($visit->notes ? "\n{$visit->notes}" : ''),
                ['type' => 'site_visit', 'lead_id' => $visit->lead_id, 'site_visit_id' => $visit->id]
            );

            if ($sent) {
                $visit->forceFill(['reminder_sent_at' => now()])->save();
            }
        }

        $this->info("Meetings: {$visits->count()}");

        $this->info("Checked: {$followUps->count()}");

        return self::SUCCESS;
    }
}
