<?php

namespace App\Domain\Reporting;

use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Reporting\Models\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-23: write an entry to the bound charity's activity log. The person is the signed-in user
 * unless given. Repeated "edited" actions of one person on one subject are written once per
 * ActivityAction::quietMinutes().
 */
final class ActivityLog
{
    /**
     * @param  array<string, mixed>  $properties  details to keep with the entry (title, email, role, dates)
     */
    public function record(ActivityAction $action, ?Model $subject = null, array $properties = [], ?User $user = null): ?Activity
    {
        $userId = $user->id ?? auth()->id();

        if ($action->quietMinutes() > 0 && Activity::query()
            ->where('action', $action)
            ->where('user_id', $userId)
            ->where('subject_type', $subject?->getMorphClass())
            ->where('subject_id', $subject?->getKey())
            ->where('created_at', '>=', now()->subMinutes($action->quietMinutes()))
            ->exists()) {
            return null;
        }

        return Activity::query()->create([
            'user_id' => $userId,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties,
        ]);
    }
}
