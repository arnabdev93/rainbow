<?php

namespace App\Console\Commands;

use App\Helpers\FirebasePushHelper;
use App\Models\FollowUp;
use Illuminate\Console\Command;

class SendFollowUpReminders extends Command
{
    protected $signature = 'followups:remind';
    protected $description = 'Send a push reminder 1 hour before the follow-up.';

    public function handle(FirebasePushHelper $push): int
    {
        $followUps = FollowUp::with(['lead.agent'])
            ->where('status', FollowUp::STATUS_OPEN)
            ->whereNull('reminder_sent_at')
            ->where('due_at', '>', now())
            ->where('due_at', '<=', now()->addHour())
            ->get();

        foreach ($followUps as $followUp) {
            $sent = $push->send(
                $followUp->lead?->agent?->device_push_token,
                'Follow-up Reminder',
                "{$followUp->lead?->client_name} - {$followUp->due_at->format('h:i A')}",
                ['type' => 'follow_up', 'lead_id' => $followUp->lead_id, 'follow_up_id' => $followUp->id]
            );

            if ($sent) {
                $followUp->forceFill(['reminder_sent_at' => now()])->save();
            }
        }

        $this->info("Checked: {$followUps->count()}");

        return self::SUCCESS;
    }
}
