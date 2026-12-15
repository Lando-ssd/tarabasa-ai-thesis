<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Practice material moves into the database (the panel's comment, December 2026: practice material should not be hard coded).
 *
 * Until now the 60 words of Balloon Pop and Word Train sat in a program file, the 43 sentences of Sentence Stars in a settings file and the
 * five topics a parent can tick in a controller, so only a developer could change them. Three tables replace them:
 *
 *   practice_topics         the reading topics. Each records who it was chosen with (an expert's name, role and date) once the Admin
 *                           has recorded it; until then it is the team's draft.
 *   practice_items          words and sentences. teacher_id NULL is the starter set (the Admin edits it for everyone); a teacher_id is
 *                           that Teacher's own item, used only for that Teacher's class.
 *   practice_item_hides     a starter item a Teacher hid for their class (it is never deleted by a Teacher).
 *
 * The migration copies today's lists in, so nothing a child sees changes on the first day. The topic of a starter word below is a
 * sample the team made up to show how a word belongs to a topic; an expert should decide the real assignment, which is why every
 * topic starts as "draft". Never edit this file after it has run: add a new migration.
 */
return new class extends Migration
{
    /** The topics a parent could tick before this (their keys are stored in learners.interests, so they must stay the same). */
    private const TOPICS = ['animals' => 'Animals', 'food' => 'Food', 'family' => 'Family', 'vehicles' => 'Vehicles', 'nature' => 'Nature'];

    /** A made-up sample of which starter word belongs to which topic. */
    private const TOPIC_OF = [
        'cat' => 'animals', 'dog' => 'animals', 'pig' => 'animals', 'hen' => 'animals', 'fox' => 'animals', 'frog' => 'animals',
        'fish' => 'animals', 'monkey' => 'animals', 'animal' => 'animals',
        'jam' => 'food', 'milk' => 'food', 'apple' => 'food', 'basket' => 'food',
        'sun' => 'nature', 'star' => 'nature', 'pond' => 'nature', 'forest' => 'nature', 'garden' => 'nature', 'planet' => 'nature',
        'bus' => 'vehicles', 'rocket' => 'vehicles',
    ];

    public function up(): void
    {
        Schema::create('practice_topics', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 40);
            // draft (the team's own list), waiting (added by the Admin, no expert yet), confirmed (an expert's name, role and date are recorded).
            $table->string('status', 12)->default('draft');
            $table->string('chosen_by', 80)->nullable();
            $table->string('chosen_role', 40)->nullable();
            $table->date('chosen_on')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('practice_items', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('text', 160);
            $table->unsignedTinyInteger('level');
            $table->string('topic_key', 40)->nullable()->index();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['teacher_id', 'kind', 'text']);
            $table->index(['kind', 'level']);
        });

        Schema::create('practice_item_hides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('practice_item_id')->constrained('practice_items')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['teacher_id', 'practice_item_id']);
        });

        $now = now();
        $sort = 0;
        foreach (self::TOPICS as $key => $name) {
            DB::table('practice_topics')->insert(['key' => $key, 'name' => $name, 'status' => 'draft', 'sort' => ++$sort, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach ($this->words() as $level => $words) {
            foreach ($words as $word) {
                DB::table('practice_items')->insert([
                    'kind' => 'word', 'text' => $word, 'level' => $level, 'topic_key' => self::TOPIC_OF[$word] ?? null,
                    'teacher_id' => null, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach ($this->sentences() as $level => $sentences) {
            foreach ($sentences as $sentence) {
                DB::table('practice_items')->insert([
                    'kind' => 'sentence', 'text' => $sentence, 'level' => $level, 'topic_key' => null,
                    'teacher_id' => null, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_item_hides');
        Schema::dropIfExists('practice_items');
        Schema::dropIfExists('practice_topics');
    }

    /** @return array<int, list<string>> */
    private function words(): array
    {
        return [
            1 => [
                'cat',
                'dog',
                'sun',
                'hat',
                'pig',
                'bed',
                'cup',
                'run',
                'big',
                'red',
                'hen',
                'bus',
                'box',
                'fox',
                'mud',
                'six',
                'wet',
                'fan',
                'jam',
                'log',
            ],
            2 => [
                'frog',
                'star',
                'milk',
                'nest',
                'lamp',
                'swim',
                'gift',
                'sock',
                'drum',
                'fish',
                'wind',
                'hand',
                'jump',
                'camp',
                'desk',
                'flag',
                'spin',
                'tent',
                'stop',
                'pond',
            ],
            3 => [
                'apple',
                'table',
                'happy',
                'forest',
                'purple',
                'animal',
                'garden',
                'yellow',
                'wonder',
                'basket',
                'monkey',
                'sudden',
                'castle',
                'jungle',
                'pencil',
                'rocket',
                'magnet',
                'dragon',
                'planet',
                'silver',
            ],
        ];
    }

    /** @return array<int, list<string>> */
    private function sentences(): array
    {
        return [
            1 => [
                'The cat sat.',
                'A dog can run.',
                'I see a pig.',
                'The sun is hot.',
                'We can hop.',
                'A big bus.',
                'The hen is wet.',
                'A fox can jump.',
                'My bed is big.',
                'A bat can fly.',
                'The pig is fat.',
                'We have a hat.',
                'The log is wet.',
                'The sun is up.',
                'The cup is hot.',
                'I can sit.',
            ],
            2 => [
                'The frog sat on a log.',
                'My dog likes to jump up.',
                'We swim in the pond.',
                'The little hen ran home.',
                'A fish can swim fast.',
                'Mom has a big blue bag.',
                'The sun is up in the sky.',
                'We play in the green grass.',
                'The cat sleeps on my bed.',
                'I can see a pink flower.',
                'The duck swims in the water.',
                'Birds sing in the morning.',
                'We eat rice and fish.',
                'The bus stops at school.',
                'My friend has a new kite.',
            ],
            3 => [
                'The little frog jumps into the pond. It makes a big splash.',
                'My family goes to the market every Sunday morning.',
                'The farmer feeds the chickens and the pigs.',
                'The girl likes to read books under the big tree.',
                'We plant seeds in the garden and water them every day.',
                'The rain stopped, and a bright rainbow came out.',
                'After school, we play games with our friends.',
                'The brave puppy ran across the field to find his ball.',
                'Dad cooks rice and chicken for our dinner.',
                'A small turtle walks slowly along the sandy beach.',
                'The teacher gave us a story about a kind lion.',
                'Our class went to the park and flew a kite.',
            ],
        ];
    }
};
