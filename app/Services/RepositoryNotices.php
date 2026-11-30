<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\OpenRepositoryListing;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The messages the shared activity list (the Repository) sends, in one place so the website and the phone app cannot differ.
 * The teacher is told when their activity is shared and when a parent gives it stars. Parents are told when a new activity is
 * shared for their child's grade. A teacher is never told which parent or child rated, a written comment is never repeated, and
 * nothing here leaves the app.
 */
class RepositoryNotices
{
    /** "Free", or the price the way the lists write it. */
    public static function price(OpenRepositoryListing $listing): string
    {
        if ($listing->price_type !== 'Paid') {
            return 'Free';
        }
        $pesos = (float) $listing->price;

        return '₱'.number_format($pesos, $pesos === floor($pesos) ? 0 : 2);
    }

    public function shared(Activity $activity, OpenRepositoryListing $listing): void
    {
        $price = self::price($listing);

        if ($teacherUserId = $listing->teacher?->user_id) {
            Notification::create([
                'recipient_user_id' => $teacherUserId,
                'learner_id' => null,
                'type' => Notification::TYPE_ACTIVITY_SHARED,
                'message' => "\"{$activity->title}\" is now shared in the Repository ({$price}). You earned 2 free credits.",
            ]);
        }

        $message = "A new {$activity->grade_level} reading activity was shared: \"{$activity->title}\" ({$price}). See it in Activities.";

        // One message under each child of that grade, because a parent's messages are grouped by child.
        Learner::where('grade_level', $activity->grade_level)->where('status', 'Active')->with('parents.user')
            ->chunkById(100, function (Collection $children) use ($message) {
                $rows = [];
                foreach ($children as $child) {
                    foreach ($child->parents as $parent) {
                        if ($parent->user?->status === 'Active') {
                            $rows[] = [
                                'recipient_user_id' => $parent->user_id,
                                'learner_id' => $child->id,
                                'type' => Notification::TYPE_NEW_SHARED_ACTIVITY,
                                'message' => $message,
                                'is_read' => false,
                            ];
                        }
                    }
                }
                if ($rows !== []) {
                    Notification::insert($rows);
                }
            });
    }

    /** A first rating, or a rating that changed. */
    public function rated(OpenRepositoryListing $listing, int $stars, bool $changed): void
    {
        $teacherUserId = $listing->teacher?->user_id;
        if (! $teacherUserId) {
            return;
        }
        $title = $listing->activity?->title ?? 'your activity';

        Notification::create([
            'recipient_user_id' => $teacherUserId,
            'learner_id' => null,
            'type' => Notification::TYPE_ACTIVITY_RATED,
            'message' => $changed
                ? "A parent changed their rating of \"{$title}\" to {$stars} out of 5 stars."
                : "A parent gave \"{$title}\" {$stars} out of 5 stars.",
        ]);
    }

    public function unreadFor(User $user): int
    {
        return $this->query($user)->where('is_read', false)->count();
    }

    /** The newest first. @return Collection<int, Notification> */
    public function recentFor(User $user, int $limit = 60): Collection
    {
        return $this->query($user)->orderByDesc('timestamp')->orderByDesc('id')->limit($limit)->get();
    }

    private function query(User $user)
    {
        return Notification::where('recipient_user_id', $user->id)->whereIn('type', Notification::REPOSITORY_TYPES);
    }
}
