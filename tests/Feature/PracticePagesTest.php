<?php

namespace Tests\Feature;

use App\Models\AdminAction;
use App\Models\Learner;
use App\Models\PracticeItem;
use App\Models\PracticeItemHide;
use App\Models\PracticeTopic;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\PracticeMaterial;
use App\Support\KnownWords;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Teacher's "Practice words" page and the Admin's "Practice" page (website). The rules themselves are in PracticeMaterialTest; here
 * the question is who may open each page, who may press each button, what the page says when a rule refuses, and what the Admin's log keeps.
 */
class PracticePagesTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function user(string $type, string $status = 'Active'): User
    {
        $n = ++$this->seq;
        $u = User::create(['first_name' => "Pat{$n}", 'last_name' => $type, 'email' => "pp{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => $type]);
        $u->forceFill(['email_verified_at' => now()])->save();
        if ($type === 'Teacher') {
            Teacher::create(['user_id' => $u->id, 'school_name' => 'Rizal ES', 'employee_id' => "PP{$n}", 'status' => $status, 'free_generation_credits_remaining' => 2]);
        }

        return $u->fresh();
    }

    private function teacher(string $status = 'Active'): User
    {
        return $this->user('Teacher', $status);
    }

    // ------------------------------------------------------------- who may open it

    public function test_visitors_parents_and_admins_cannot_open_the_teachers_page_and_teachers_cannot_open_the_admins(): void
    {
        $this->get(route('teacher.practice.index'))->assertRedirect(route('login'));
        $this->get(route('admin.practice'))->assertRedirect(route('login'));

        $this->actingAs($this->user('Parent'))->get(route('teacher.practice.index'))->assertForbidden();
        $this->actingAs($this->user('Admin'))->get(route('teacher.practice.index'))->assertForbidden();
        $this->actingAs($this->teacher())->get(route('admin.practice'))->assertForbidden();
        $this->actingAs($this->user('Parent'))->get(route('admin.practice'))->assertForbidden();
    }

    public function test_only_the_admin_can_press_the_admin_buttons(): void
    {
        $item = PracticeItem::starter()->where('text', 'cat')->first();
        $topic = PracticeTopic::where('key', 'animals')->first();
        $calls = [
            ['post', route('admin.practice.topics.store'), ['topic' => 'Weather']],
            ['post', route('admin.practice.topics.expert', $topic), ['chosen_by' => 'Ma. Santos', 'chosen_role' => 'Grade 1 teacher', 'chosen_on' => '2026-12-10']],
            ['post', route('admin.practice.starter.store', 'word'), ['text' => 'mango']],
            ['delete', route('admin.practice.starter.destroy', $item), []],
            ['post', route('admin.practice.starter.topic', $item), ['topic' => 'food']],
        ];

        foreach ([$this->teacher(), $this->user('Parent')] as $who) {
            foreach ($calls as [$method, $url, $data]) {
                $this->actingAs($who)->{$method}($url, $data)->assertForbidden();
            }
        }

        $this->assertNull(PracticeTopic::where('key', 'weather')->first());
        $this->assertNull(PracticeItem::where('text', 'mango')->first());
        $this->assertTrue(PracticeItem::whereKey($item->id)->exists());
        $this->assertSame('draft', $topic->fresh()->status);
    }

    // ------------------------------------------------------------- the Teacher's page

    public function test_the_teacher_page_shows_the_three_tabs_with_the_starter_set(): void
    {
        $teacher = $this->teacher();

        $this->actingAs($teacher)->get(route('teacher.practice.index'))
            ->assertOk()->assertSee('Practice words')->assertSee('Your own words')->assertSee('3 letters')->assertSee('cat')->assertSee('apple');
        $this->actingAs($teacher)->get(route('teacher.practice.index', ['tab' => 'sentences']))
            ->assertOk()->assertSee('Your own sentences')->assertSee('The cat sat.');
        $this->actingAs($teacher)->get(route('teacher.practice.index', ['tab' => 'topics']))
            ->assertOk()->assertSee('Animals')->assertSee("Team's draft")->assertSee('Written by the team. No expert has been asked yet.')->assertSee('Some topics are still the team');
    }

    public function test_an_unknown_tab_shows_the_words(): void
    {
        $this->actingAs($this->teacher())->get(route('teacher.practice.index', ['tab' => 'nonsense']))->assertOk()->assertSee('Your own words');
    }

    public function test_a_teacher_adds_a_word_and_sees_it_with_its_level(): void
    {
        $teacher = $this->teacher();

        $this->actingAs($teacher)->post(route('teacher.practice.words.store'), ['word' => 'Farm', 'topic' => 'animals'])
            ->assertRedirect(route('teacher.practice.index', ['tab' => 'words']))
            ->assertSessionHas('status', 'Added "farm" to Level 2. Games for your class can use it now.');

        $this->actingAs($teacher)->get(route('teacher.practice.index'))->assertSee('farm')->assertSee('1 of 200 used');
        $this->assertDatabaseHas('practice_items', ['text' => 'farm', 'teacher_id' => $teacher->teacher->id, 'topic_key' => 'animals', 'level' => 2]);
    }

    public function test_a_refused_word_comes_back_to_the_window_with_the_reason_and_what_was_typed(): void
    {
        $teacher = $this->teacher();

        $response = $this->actingAs($teacher)->from(route('teacher.practice.index'))->post(route('teacher.practice.words.store'), ['word' => 'go']);
        $response->assertRedirect(route('teacher.practice.index'))->assertSessionHasErrors(['word' => 'Too short. Games use words of 3 letters or more.']);

        // Followed to the page it comes back to: the window opens again by itself, with the reason and what was typed.
        $this->actingAs($teacher)->from(route('teacher.practice.index'))->followingRedirects()->post(route('teacher.practice.words.store'), ['word' => 'go'])
            ->assertOk()->assertSee('Too short. Games use words of 3 letters or more.')->assertSee('data-autoopen', false)->assertSee('value="go"', false);
        $this->assertSame(0, PracticeItem::whereNotNull('teacher_id')->count());
    }

    public function test_a_word_is_required_and_cannot_be_an_array(): void
    {
        $teacher = $this->teacher();

        $this->actingAs($teacher)->post(route('teacher.practice.words.store'), [])->assertSessionHasErrors('word');
        $this->actingAs($teacher)->post(route('teacher.practice.words.store'), ['word' => ['a', 'b']])->assertSessionHasErrors('word');
        $this->actingAs($teacher)->post(route('teacher.practice.words.store'), ['word' => str_repeat('a', 41)])->assertSessionHasErrors('word');
        $this->assertSame(0, PracticeItem::whereNotNull('teacher_id')->count());
    }

    public function test_a_teacher_adds_and_removes_a_sentence(): void
    {
        $teacher = $this->teacher();

        $this->actingAs($teacher)->post(route('teacher.practice.sentences.store'), ['sentence' => 'the cow eats grass'])->assertSessionHas('status');
        $item = PracticeItem::where('text', 'The cow eats grass.')->first();
        $this->assertNotNull($item);

        $this->actingAs($teacher)->delete(route('teacher.practice.items.destroy', $item))->assertRedirect(route('teacher.practice.index', ['tab' => 'sentences']));
        $this->assertFalse(PracticeItem::whereKey($item->id)->exists());
    }

    public function test_a_teacher_hides_and_brings_back_a_starter_word_from_the_page(): void
    {
        $teacher = $this->teacher();
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->actingAs($teacher)->post(route('teacher.practice.items.hide', $cat))->assertRedirect(route('teacher.practice.index', ['tab' => 'words']));
        $this->assertSame(1, PracticeItemHide::where('teacher_id', $teacher->teacher->id)->count());
        $this->actingAs($teacher)->get(route('teacher.practice.index'))->assertSee('You hid 1 starter word for your class');

        $this->actingAs($teacher)->post(route('teacher.practice.items.unhide', $cat));
        $this->assertSame(0, PracticeItemHide::count());
    }

    public function test_hiding_too_many_is_refused_with_the_reason_on_the_page(): void
    {
        $teacher = $this->teacher();
        $words = PracticeItem::starter()->ofKind('word')->where('level', 1)->orderBy('id')->get();
        foreach ($words->take(5) as $w) {
            $this->actingAs($teacher)->post(route('teacher.practice.items.hide', $w));
        }

        $this->actingAs($teacher)->from(route('teacher.practice.index'))->post(route('teacher.practice.items.hide', $words[5]))
            ->assertSessionHasErrors(['item' => 'Keep at least 15 starter words in each level, so every game has enough to use.']);
        $this->actingAs($teacher)->from(route('teacher.practice.index'))->followingRedirects()->post(route('teacher.practice.items.hide', $words[5]))
            ->assertOk()->assertSee('Keep at least 15 starter words in each level');
    }

    public function test_a_teacher_cannot_remove_or_change_what_is_not_theirs(): void
    {
        $mine = $this->teacher();
        $other = $this->teacher();
        $theirs = app(PracticeMaterial::class)->addWord($other->teacher, 'farm');
        $starter = PracticeItem::starter()->where('text', 'cat')->first();

        $this->actingAs($mine)->delete(route('teacher.practice.items.destroy', $theirs))->assertNotFound();
        $this->actingAs($mine)->delete(route('teacher.practice.items.destroy', $starter))->assertNotFound();
        $this->actingAs($mine)->post(route('teacher.practice.items.topic', $theirs), ['topic' => 'food'])->assertNotFound();
        $this->actingAs($mine)->post(route('teacher.practice.items.topic', $starter), ['topic' => 'food'])->assertNotFound();
        $this->actingAs($mine)->post(route('teacher.practice.items.hide', $theirs))->assertNotFound();

        $this->assertTrue(PracticeItem::whereKey($theirs->id)->exists());
        $this->assertTrue(PracticeItem::whereKey($starter->id)->exists());
        $this->assertNotSame('food', $theirs->fresh()->topic_key);
    }

    public function test_a_teacher_changes_the_topic_of_their_own_word_and_a_bad_topic_is_refused(): void
    {
        $teacher = $this->teacher();
        $own = app(PracticeMaterial::class)->addWord($teacher->teacher, 'farm');

        $this->actingAs($teacher)->post(route('teacher.practice.items.topic', $own), ['topic' => 'nature'])->assertSessionHas('status', 'Topic saved.');
        $this->assertSame('nature', $own->fresh()->topic_key);

        $this->actingAs($teacher)->from(route('teacher.practice.index'))->post(route('teacher.practice.items.topic', $own), ['topic' => 'weather'])->assertSessionHasErrors('topic');
        $this->assertSame('nature', $own->fresh()->topic_key);

        $this->actingAs($teacher)->post(route('teacher.practice.items.topic', $own), ['topic' => ''])->assertSessionHas('status');
        $this->assertNull($own->fresh()->topic_key);
    }

    public function test_leaving_the_topic_out_is_refused_and_never_clears_a_topic(): void
    {
        $teacher = $this->teacher();
        $admin = $this->user('Admin');
        $own = app(PracticeMaterial::class)->addWord($teacher->teacher, 'farm', 'animals');
        $hat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->actingAs($teacher)->from(route('teacher.practice.index'))->post(route('teacher.practice.items.topic', $own), [])->assertSessionHasErrors('topic');
        $this->actingAs($admin)->from(route('admin.practice', ['tab' => 'words']))->post(route('admin.practice.starter.topic', $hat), [])->assertSessionHasErrors('topic');

        $this->assertSame('animals', $own->fresh()->topic_key);
        $this->assertSame('animals', $hat->fresh()->topic_key);
        $this->assertSame(0, AdminAction::count());
    }

    public function test_a_pending_teacher_can_look_but_not_change(): void
    {
        $pending = $this->teacher('Pending');
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->actingAs($pending)->get(route('teacher.practice.index'))->assertOk()->assertSee('Changing the lists is locked');

        $this->actingAs($pending)->post(route('teacher.practice.words.store'), ['word' => 'farm'])->assertRedirect()->assertSessionMissing('status');
        $this->actingAs($pending)->post(route('teacher.practice.items.hide', $cat))->assertRedirect();
        $this->assertSame(0, PracticeItem::whereNotNull('teacher_id')->count());
        $this->assertSame(0, PracticeItemHide::count());
    }

    public function test_a_teachers_words_reach_only_their_own_classes_children(): void
    {
        $teacher = $this->teacher();
        $other = $this->teacher();
        $this->actingAs($teacher)->post(route('teacher.practice.words.store'), ['word' => 'farm']);

        $kid = fn (User $t) => Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => SchoolClass::create(['teacher_id' => $t->teacher->id, 'name' => 'S'.$t->id, 'grade_level' => 'Grade 1', 'section' => 'S'.$t->id, 'school_year' => SchoolClass::currentSchoolYear()])->id,
            'first_name' => 'Ana', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1', 'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'points' => 0, 'streak' => 0, 'reading_rung' => 2,
        ]);
        $material = app(PracticeMaterial::class);

        $this->assertContains('farm', $material->poolsFor($kid($teacher))['words'][2]['class']);
        $this->assertNotContains('farm', $material->poolsFor($kid($other))['words'][2]['class']);
    }

    // ------------------------------------------------------------- the Admin's page

    public function test_the_admin_page_shows_topics_words_and_sentences(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->get(route('admin.practice'))->assertOk()->assertSee('Record the expert')->assertSee('Animals')->assertSee('5 topics. 0 confirmed.');
        $this->actingAs($admin)->get(route('admin.practice', ['tab' => 'words']))->assertOk()->assertSee('60 starter words.')->assertSee('apple');
        $this->actingAs($admin)->get(route('admin.practice', ['tab' => 'sentences']))->assertOk()->assertSee('43 starter sentences.')->assertSee('The cat sat.');
    }

    public function test_the_admin_adds_a_topic_and_it_shows_up_for_parents_and_teachers(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->post(route('admin.practice.topics.store'), ['topic' => 'Weather'])->assertRedirect(route('admin.practice'))->assertSessionHas('status');

        $this->assertArrayHasKey('weather', PracticeTopic::options());
        $this->actingAs($this->teacher())->get(route('teacher.practice.index', ['tab' => 'topics']))->assertSee('Weather')->assertSee('Added by the Admin. No expert has been asked yet.');
        $this->assertDatabaseHas('admin_actions', ['action' => 'added_topic', 'target_name' => 'Weather', 'target_role' => 'Practice', 'target_user_id' => null, 'admin_user_id' => $admin->id]);
    }

    public function test_a_bad_topic_name_is_refused(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->from(route('admin.practice'))->post(route('admin.practice.topics.store'), ['topic' => 'Fun 123'])->assertSessionHasErrors('topic');
        $this->actingAs($admin)->from(route('admin.practice'))->post(route('admin.practice.topics.store'), ['topic' => 'animals'])->assertSessionHasErrors(['topic' => 'This topic is already in the list.']);
        $this->assertSame(5, PracticeTopic::count());
        $this->assertSame(0, AdminAction::count());
    }

    public function test_the_admin_records_the_expert_and_the_log_keeps_it(): void
    {
        $admin = $this->user('Admin');
        $topic = PracticeTopic::where('key', 'animals')->first();

        $this->actingAs($admin)->post(route('admin.practice.topics.expert', $topic), ['chosen_by' => 'Ma. Santos', 'chosen_role' => 'Grade 1 teacher', 'chosen_on' => '2026-12-10'])
            ->assertRedirect(route('admin.practice'))->assertSessionHas('status');

        $this->assertSame('confirmed', $topic->fresh()->status);
        $this->actingAs($admin)->get(route('admin.practice'))->assertSee('Confirmed with Ma. Santos, Grade 1 teacher, 10 Dec 2026')->assertSee('5 topics. 1 confirmed.');
        $this->actingAs($this->teacher())->get(route('teacher.practice.index', ['tab' => 'topics']))->assertSee('Confirmed with Ma. Santos');

        $log = AdminAction::where('action', 'recorded_expert')->first();
        $this->assertSame('Animals', $log->target_name);
        $this->assertStringContainsString('Ma. Santos', $log->detail);
        $this->actingAs($admin)->get(route('admin.log'))->assertOk()->assertSee('recorded the expert for the practice topic')->assertSee('Animals');
    }

    public function test_a_bad_expert_record_is_refused_and_leaves_the_topic_as_it_was(): void
    {
        $admin = $this->user('Admin');
        $topic = PracticeTopic::where('key', 'animals')->first();

        $this->actingAs($admin)->from(route('admin.practice'))->post(route('admin.practice.topics.expert', $topic), ['chosen_by' => '', 'chosen_role' => 'Grade 1 teacher', 'chosen_on' => '2026-12-10'])->assertSessionHasErrors('chosen_by');
        $this->actingAs($admin)->from(route('admin.practice'))->post(route('admin.practice.topics.expert', $topic), ['chosen_by' => 'Ma. Santos', 'chosen_role' => 'The king', 'chosen_on' => '2026-12-10'])->assertSessionHasErrors('chosen_role');
        $this->actingAs($admin)->from(route('admin.practice'))->post(route('admin.practice.topics.expert', $topic), ['chosen_by' => 'Ma. Santos', 'chosen_role' => 'Grade 1 teacher', 'chosen_on' => now()->addDays(2)->format('Y-m-d')])->assertSessionHasErrors('chosen_on');

        $this->assertSame('draft', $topic->fresh()->status);
        $this->assertSame(0, AdminAction::count());
    }

    public function test_the_admin_adds_a_starter_word_and_the_log_says_so(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->post(route('admin.practice.starter.store', 'word'), ['text' => 'Mango', 'topic' => 'food'])->assertRedirect(route('admin.practice', ['tab' => 'words']));

        $this->assertDatabaseHas('practice_items', ['text' => 'mango', 'teacher_id' => null, 'level' => 3, 'topic_key' => 'food']);
        $this->assertTrue(KnownWords::has('mango'));
        $this->assertDatabaseHas('admin_actions', ['action' => 'added_starter', 'target_name' => 'mango', 'detail' => 'Word, level 3']);
    }

    public function test_a_refused_starter_word_shows_its_reason_in_the_window(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->from(route('admin.practice', ['tab' => 'words']))->post(route('admin.practice.starter.store', 'word'), ['text' => 'cat'])
            ->assertSessionHasErrors(['text_word' => 'This word is already in the list.']);
        $this->actingAs($admin)->from(route('admin.practice', ['tab' => 'words']))->post(route('admin.practice.starter.store', 'word'), ['text' => ''])->assertSessionHasErrors('text');
        $this->actingAs($admin)->get(route('admin.practice', ['tab' => 'words']))->assertOk();
    }

    public function test_the_starter_kind_in_the_address_must_be_word_or_sentence(): void
    {
        $this->actingAs($this->user('Admin'))->post('/admin/practice/starter/book', ['text' => 'x'])->assertNotFound();
    }

    public function test_the_admin_adds_and_removes_a_starter_sentence(): void
    {
        $admin = $this->user('Admin');

        $this->actingAs($admin)->post(route('admin.practice.starter.store', 'sentence'), ['text' => 'we plant a little seed'])->assertRedirect(route('admin.practice', ['tab' => 'sentences']));
        $item = PracticeItem::where('text', 'We plant a little seed.')->first();
        $this->assertNotNull($item);

        $this->actingAs($admin)->delete(route('admin.practice.starter.destroy', $item))->assertRedirect(route('admin.practice', ['tab' => 'sentences']));
        $this->assertFalse(PracticeItem::whereKey($item->id)->exists());
        $this->assertSame(['added_starter', 'removed_starter'], AdminAction::orderBy('id')->pluck('action')->all());
    }

    public function test_the_admin_cannot_remove_a_teachers_own_word_or_go_below_the_minimum(): void
    {
        $admin = $this->user('Admin');
        $own = app(PracticeMaterial::class)->addWord($this->teacher()->teacher, 'farm');

        $this->actingAs($admin)->delete(route('admin.practice.starter.destroy', $own))->assertNotFound();
        $this->assertTrue(PracticeItem::whereKey($own->id)->exists());

        config(['practice_material.min_starter.word' => 20]);
        $cat = PracticeItem::starter()->where('text', 'cat')->first();
        $this->actingAs($admin)->from(route('admin.practice', ['tab' => 'words']))->delete(route('admin.practice.starter.destroy', $cat))
            ->assertSessionHasErrors(['item' => 'A level keeps at least 20 starter words, so every game has enough to use.']);
        $this->assertTrue(PracticeItem::whereKey($cat->id)->exists());
        $this->assertSame(0, AdminAction::count());
    }

    public function test_the_admin_changes_the_topic_of_a_starter_word_but_not_a_teachers_word(): void
    {
        $admin = $this->user('Admin');
        $hat = PracticeItem::starter()->where('text', 'hat')->first();
        $own = app(PracticeMaterial::class)->addWord($this->teacher()->teacher, 'farm');

        $this->actingAs($admin)->post(route('admin.practice.starter.topic', $hat), ['topic' => 'family'])->assertSessionHas('status');
        $this->assertSame('family', $hat->fresh()->topic_key);
        $this->assertDatabaseHas('admin_actions', ['action' => 'changed_starter_topic', 'target_name' => 'hat', 'detail' => 'Now in Family']);

        $this->actingAs($admin)->post(route('admin.practice.starter.topic', $own), ['topic' => 'family'])->assertNotFound();
        $this->assertNull($own->fresh()->topic_key);
    }

    // ------------------------------------------------------------- a parent sees the topic list the Admin keeps

    public function test_a_new_topic_is_something_a_parent_can_tick_for_a_child(): void
    {
        $admin = $this->user('Admin');
        $this->actingAs($admin)->post(route('admin.practice.topics.store'), ['topic' => 'Weather']);

        $this->actingAs($this->user('Parent'))->get(route('parent.children.create'))->assertOk()->assertSee('value="weather"', false)->assertSee('value="animals"', false);
    }
}
