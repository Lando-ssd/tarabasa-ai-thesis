<?php

namespace Tests\Feature;

use App\Http\Controllers\LearnerController;
use App\Models\ParentAccount;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ParentScreenSettings;
use App\Support\ErrorPatterns;
use App\Support\ReadingLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A parent may read their OWN screens in English, Filipino or Cebuano, at three text sizes (config/parent_ui.php). Nothing else changes:
 * not a teacher's or a child's screens, not the four step names, not the legal wording. The two translation files are a draft; what is
 * checked here is that they are complete and keep every placeholder, not that the wording is good (a speaker has to read them).
 */
class ParentLanguageTest extends TestCase
{
    use RefreshDatabase;

    /** The files whose words a parent reads. */
    private const SOURCES = [
        'resources/views/layouts/parent-shell.blade.php',
        'resources/views/partials/profile-photo-card.blade.php',
        'app/Support/ParentInsights.php',
        'app/Support/ParentWords.php',
        'app/Support/CheckExplanation.php',
        'app/Services/ArchiveService.php',
        'app/Http/Controllers/LearnerController.php',
        'app/Services/LearnerPinService.php',
        'app/Http/Controllers/RepositoryController.php',
        'app/Http/Controllers/ProfileController.php',
        'app/Http/Controllers/Api/ParentApiController.php',
        'app/Http/Controllers/Api/ProfileApiController.php',
    ];

    private int $seq = 0;

    private function parentUser(): User
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Maria', 'last_name' => "Santos{$n}", 'email' => "lang{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        $user->forceFill(['email_verified_at' => now()])->save();
        ParentAccount::create(['user_id' => $user->id]);

        return $user;
    }

    private function teacherUser(): User
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Ana', 'last_name' => "Reyes{$n}", 'email' => "langt{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();
        Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "LG{$n}", 'status' => 'Active', 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1']]);

        return $user;
    }

    /** @return array<string, string> */
    private function words(string $language): array
    {
        return json_decode((string) file_get_contents(base_path("lang/{$language}.json")), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_a_parent_starts_in_english_at_normal_size(): void
    {
        $this->actingAs($this->parentUser())->get(route('parent.dashboard'))->assertOk()
            ->assertSee('lang="en" data-text="normal"', false)
            ->assertSee('No children added yet');
    }

    public function test_the_choice_is_saved_and_used_on_every_parent_page(): void
    {
        $user = $this->parentUser();

        $this->actingAs($user)->from(route('parent.dashboard'))->post(route('parent.preferences'), ['language' => 'ceb'])
            ->assertRedirect(route('parent.dashboard'));
        $this->actingAs($user)->post(route('parent.preferences'), ['text_size' => 'larger']);

        $this->assertSame(['ceb', 'larger'], [$user->parentProfile->fresh()->ui_language, $user->parentProfile->fresh()->ui_text_size]);

        $words = $this->words('ceb');
        foreach (['parent.dashboard' => 'No children added yet', 'parent.progress' => 'No progress to show yet', 'parent.repository.index' => 'Add a child first', 'parent.children.index' => 'Add your first child'] as $route => $english) {
            $this->actingAs($user->fresh())->get(route($route))->assertOk()
                ->assertSee('lang="ceb" data-text="larger"', false)
                ->assertSee($words[$english])
                ->assertDontSee($english);
        }

        // The add-child steps are focused pages without the menu; they follow the choice too. The consent wording stays English.
        $this->actingAs($user->fresh())->get(route('parent.children.create'))->assertOk()
            ->assertSee('lang="ceb" data-text="larger"', false)
            ->assertSee($words['Choose an avatar'])
            ->assertSee('Before we save');
    }

    public function test_a_wrong_choice_is_refused_and_a_teacher_cannot_use_it(): void
    {
        $parent = $this->parentUser();
        $this->actingAs($parent)->post(route('parent.preferences'), ['language' => 'fr', 'text_size' => 'huge'])->assertSessionHasErrors(['language', 'text_size']);
        $this->assertSame('en', ParentScreenSettings::of($parent->fresh())['language']);

        $teacher = $this->teacherUser();
        $this->actingAs($teacher)->post(route('parent.preferences'), ['language' => 'fil']);
        $this->assertSame('en', ParentScreenSettings::of($teacher)['language']);
        $this->actingAs($teacher)->get(route('teacher.profile.edit'))->assertOk()->assertSee('Profile photo');
    }

    public function test_one_parents_choice_does_not_change_another_persons_screens(): void
    {
        $filipino = $this->parentUser();
        $other = $this->parentUser();
        ParentScreenSettings::save($filipino, ['language' => 'fil']);

        $this->actingAs($filipino->fresh())->get(route('parent.dashboard'))->assertSee($this->words('fil')['No children added yet']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($other)->get(route('parent.dashboard'))->assertSee('No children added yet');
    }

    public function test_the_phone_app_reads_and_saves_the_same_choice(): void
    {
        $user = $this->parentUser();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->getJson('/api/parent/preferences')->assertOk()
            ->assertJsonPath('language', 'en')->assertJsonPath('textSize', 'normal')
            ->assertJsonPath('languages.2.key', 'ceb')->assertJsonPath('textSizes.1.scale', 1.12);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson('/api/parent/preferences', ['language' => 'fil', 'text_size' => 'large'])->assertOk()
            ->assertJsonPath('language', 'fil')->assertJsonPath('textSize', 'large');
        $this->assertSame('fil', $user->parentProfile->fresh()->ui_language);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson('/api/parent/preferences', ['language' => 'xx'])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $teacher = $this->teacherUser()->createToken('mobile')->plainTextToken;
        $this->withToken($teacher)->getJson('/api/parent/preferences')->assertForbidden();
    }

    public function test_every_word_a_parent_reads_is_in_both_files(): void
    {
        $keys = [];
        $files = array_map('base_path', self::SOURCES);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/parent'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname();
        }

        foreach ($files as $file) {
            preg_match_all('/__\(\s*(?:\'((?:\\\\.|[^\'\\\\])*)\'|"((?:\\\\.|[^"\\\\])*)")/', (string) file_get_contents($file), $found, PREG_SET_ORDER);
            foreach ($found as $match) {
                $keys[] = stripslashes(($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? ''));
            }
        }

        // The words that come from a list instead of being written in the page.
        $keys = array_merge(
            $keys,
            ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', 'Today', 'Yesterday', 'This week', 'Earlier', 'First check not done', 'Not assessed'],
            array_values(LearnerController::SUPPORTS),
            array_values(\App\Models\PracticeTopic::options()),
            array_column(ReadingLevel::STEPS, 'skill'),
            array_column(ErrorPatterns::CATEGORIES, 'label'),
            array_column(ErrorPatterns::CATEGORIES, 'parent'),
            array_column(ErrorPatterns::CATEGORIES, 'tip'),
            array_column(config('matatag_subdomains.labels'), 'label'),
            array_values(config('matatag_subdomains.difficulty_words')),
            array_column(config('activity_competencies.competencies'), 'label'),
            array_values(config('activity_competencies.activity_type_labels')),
            config('activity_levels.tiers'),
            array_column(config('parent_ui.text_sizes'), 'name'),
        );
        foreach (['minute', 'hour', 'day', 'week', 'month', 'year'] as $unit) {
            array_push($keys, "1 {$unit} ago", ":count {$unit}s ago");
        }

        $this->assertGreaterThan(300, count(array_unique($keys)), 'the words were not collected');

        foreach (['fil', 'ceb'] as $language) {
            $missing = array_values(array_diff(array_unique($keys), array_keys($this->words($language))));
            $this->assertSame([], $missing, "lang/{$language}.json lacks these");
        }
    }

    public function test_no_translation_drops_or_invents_a_placeholder(): void
    {
        $placeholders = function (string $text): array {
            preg_match_all('/:[a-z]+/', $text, $found);
            $list = array_values(array_unique($found[0]));
            sort($list);

            return $list;
        };

        foreach (['fil', 'ceb'] as $language) {
            foreach ($this->words($language) as $english => $translated) {
                $this->assertNotSame('', trim($translated), "{$language}: empty for {$english}");
                $this->assertSame($placeholders($english), $placeholders($translated), "{$language}: placeholders differ for {$english}");
            }
        }
    }
}
