<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Database\Eloquent\Model;

/** Optional "remind me" date on a create form, saved as a normal follow-up. */
trait SchedulesFirstFollowUp
{
    protected function followUpRules(): array
    {
        return ['follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after:today']];
    }

    public function scheduleFirstFollowUp(Model $subject, string $reason): void
    {
        if (blank($this->validated('follow_up_on'))) {
            return;
        }

        $subject->followUps()->create([
            'due_at' => $this->date('follow_up_on')->setTime(10, 0),
            'reason' => $reason,
        ]);
    }
}
