<?php

namespace Tests\Feature;

use App\Support\PracticeRules;
use Tests\TestCase;

/**
 * The rules a practice word or sentence must follow (config/practice_material.php). One class checks them for the website and
 * the phone, so they cannot disagree. The messages are written for a teacher, in plain words.
 */
class PracticeRulesTest extends TestCase
{
    public function test_a_word_is_accepted_and_its_level_follows_its_length(): void
    {
        $this->assertSame(['ok' => true, 'text' => 'cow', 'level' => 1, 'message' => 'Goes in Level 1, 3 letters. It is saved in small letters.'], PracticeRules::word(' cow '));
        $this->assertSame(2, PracticeRules::word('farm')['level']);
        $this->assertSame(3, PracticeRules::word('apple')['level']);
        $this->assertSame(3, PracticeRules::word('chickens')['level']);
    }

    public function test_a_word_is_saved_in_small_letters(): void
    {
        $this->assertSame('barn', PracticeRules::word('BARN')['text']);
    }

    public function test_a_capital_letter_gets_a_warning_about_names_but_is_still_accepted(): void
    {
        $result = PracticeRules::word('Mango');

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('capital letter', $result['message']);
        $this->assertStringContainsString('name', $result['message']);
    }

    public function test_a_word_with_a_number_a_sign_or_a_space_is_refused(): void
    {
        $this->assertFalse(PracticeRules::word('ab3')['ok']);
        $this->assertStringContainsString('letters only', PracticeRules::word('ab3')['message']);
        $this->assertFalse(PracticeRules::word('cow!')['ok']);
        $this->assertFalse(PracticeRules::word('two words')['ok']);
        $this->assertStringContainsString('Sentences', PracticeRules::word('two words')['message']);
    }

    public function test_a_word_that_is_too_short_or_too_long_is_refused(): void
    {
        $this->assertSame('Too short. Games use words of 3 letters or more.', PracticeRules::word('go')['message']);
        $this->assertFalse(PracticeRules::word('go')['ok']);
        $this->assertFalse(PracticeRules::word('abcdefghijk')['ok']);
        $this->assertTrue(PracticeRules::word('abcdefghij')['ok']);
    }

    public function test_an_apostrophe_is_allowed_and_not_counted_as_a_letter(): void
    {
        $this->assertTrue(PracticeRules::word("don't")['ok']);
        $this->assertSame(2, PracticeRules::word("don't")['level']);
        $this->assertSame(3, PracticeRules::word("wouldn't")['level']);
        $this->assertFalse(PracticeRules::word("it'")['ok']);
    }

    public function test_an_empty_word_is_refused_with_a_hint(): void
    {
        $this->assertFalse(PracticeRules::word('   ')['ok']);
    }

    public function test_a_sentence_is_accepted_and_its_level_follows_its_word_count(): void
    {
        $three = PracticeRules::sentence('the cow eats grass');
        $this->assertTrue($three['ok']);
        $this->assertSame('The cow eats grass.', $three['text']);
        $this->assertSame(1, $three['level']);
        $this->assertSame(1, PracticeRules::sentence('A big bus.')['level']);
        $this->assertSame(2, PracticeRules::sentence('The frog sat on a log.')['level']);
        $this->assertSame(3, PracticeRules::sentence('My family goes to the market every Sunday morning.')['level']);
    }

    public function test_a_sentence_keeps_its_own_end_mark(): void
    {
        $this->assertSame('Can the cow run?', PracticeRules::sentence('can the cow run?')['text']);
    }

    public function test_a_sentence_with_a_number_or_a_sign_is_refused(): void
    {
        $this->assertFalse(PracticeRules::sentence('I have 3 hens')['ok']);
        $this->assertStringContainsString('Numbers', PracticeRules::sentence('I have 3 hens')['message']);
        $this->assertFalse(PracticeRules::sentence('The cow @ home')['ok']);
    }

    public function test_a_sentence_that_is_too_short_or_too_long_is_refused(): void
    {
        $this->assertFalse(PracticeRules::sentence('Go now')['ok']);
        $this->assertStringContainsString('at least 3 words', PracticeRules::sentence('Go now')['message']);
        $thirteen = 'The farm has one big red barn and a very little pig today';
        $this->assertSame(13, count(explode(' ', $thirteen)));
        $this->assertFalse(PracticeRules::sentence($thirteen)['ok']);
        $twelve = 'The farm has one big red barn and a very little pig';
        $this->assertTrue(PracticeRules::sentence($twelve)['ok']);
    }

    public function test_two_sentences_that_differ_only_by_capitals_and_marks_are_the_same(): void
    {
        $this->assertSame(PracticeRules::sentenceKey('The cow eats grass.'), PracticeRules::sentenceKey('the cow eats  grass'));
    }

    public function test_the_numbers_come_from_the_settings_file(): void
    {
        config(['practice_material.min_letters' => 4]);

        $this->assertFalse(PracticeRules::word('cow')['ok']);
        $this->assertSame('Too short. Games use words of 4 letters or more.', PracticeRules::word('cow')['message']);
    }
}
