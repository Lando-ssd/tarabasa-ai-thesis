<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A reading topic (Animals, Food, ...). The Admin keeps the list. A topic is the team's "draft" until the Admin records who it was chosen
 * with (an expert's name, role and the date), then it is "confirmed"; one the Admin added later waits for an expert ("waiting").
 * The panel asked that topics be chosen in consultation with an expert: the app cannot choose them, it keeps the record.
 *
 * A parent ticks the topics a child likes (learners.interests holds their keys); a practice word can belong to one topic.
 */
class PracticeTopic extends Model
{
    public const DRAFT = 'draft';

    public const WAITING = 'waiting';

    public const CONFIRMED = 'confirmed';

    protected $fillable = ['key', 'name', 'status', 'chosen_by', 'chosen_role', 'chosen_on', 'sort'];

    protected function casts(): array
    {
        return ['chosen_on' => 'date'];
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    /** @var array<string, string>|null */
    private static ?array $options = null;

    /**
     * @return array<string, string> key => name, in the Admin's order: what a parent ticks and a teacher picks from. Read once per request,
     *                               because a class window shows many learners and each one names their topics.
     */
    public static function options(): array
    {
        return self::$options ??= static::query()->ordered()->pluck('name', 'key')->all();
    }

    /** Read the list again next time (a topic was added, or a test started with a fresh database). */
    public static function forgetOptions(): void
    {
        self::$options = null;
    }

    public static function nameOf(string $key): ?string
    {
        return static::options()[$key] ?? null;
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::CONFIRMED;
    }

    /** "Confirmed with Name, Role, 18 Dec 2026", "Waiting for the expert" or "The team's draft": one phrase for every screen. */
    public function statusLine(): string
    {
        return match ($this->status) {
            self::CONFIRMED => 'Confirmed with '.$this->chosen_by.', '.$this->chosen_role.', '.$this->chosen_on?->format('j M Y'),
            self::WAITING => 'Waiting for the expert',
            default => "The team's draft",
        };
    }

    /** The short label on a topic's badge: Confirmed, Waiting or Team's draft. */
    public function badge(): string
    {
        return match ($this->status) {
            self::CONFIRMED => 'Confirmed',
            self::WAITING => 'Waiting',
            default => "Team's draft",
        };
    }

    /** The line under a topic's name: who it was chosen with, or plainly that nobody has been asked yet. */
    public function explain(): string
    {
        return match ($this->status) {
            self::CONFIRMED => $this->statusLine(),
            self::WAITING => 'Added by the Admin. No expert has been asked yet.',
            default => 'Written by the team. No expert has been asked yet.',
        };
    }
}
