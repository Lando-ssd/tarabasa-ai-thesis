<?php

namespace App\Http\Controllers;

use App\Models\AdminAction;
use App\Models\PracticeItem;
use App\Models\PracticeTopic;
use App\Services\PracticeMaterial;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Admin's "Practice" page: the reading topics (each with a record of the expert it was chosen with) and the starter set of words
 * and sentences every class begins with. Every change is written to the Activity log, because it reaches every child. Website only.
 */
class AdminPracticeController extends Controller
{
    public function __construct(private PracticeMaterial $material)
    {
    }

    public function index(): View
    {
        $words = PracticeItem::starter()->ofKind(PracticeItem::WORD)->orderBy('level')->orderBy('text')->get()->groupBy('level');
        $sentences = PracticeItem::starter()->ofKind(PracticeItem::SENTENCE)->orderBy('level')->orderBy('id')->get()->groupBy('level');
        $topics = PracticeTopic::query()->ordered()->get();
        // The starter words only: a teacher's own words belong to that teacher's class and are not the Admin's to count.
        $counts = PracticeItem::starter()->whereNotNull('topic_key')->selectRaw('topic_key, count(*) as n')->groupBy('topic_key')->pluck('n', 'topic_key');

        return view('admin.practice', [
            'topics' => $topics,
            'topicWordCounts' => $counts,
            'words' => $words,
            'sentences' => $sentences,
            'topicOptions' => $this->material->topicOptions(),
            'roles' => (array) config('practice_material.expert_roles'),
            'ownCounts' => [
                'words' => PracticeItem::whereNotNull('teacher_id')->ofKind(PracticeItem::WORD)->count(),
                'sentences' => PracticeItem::whereNotNull('teacher_id')->ofKind(PracticeItem::SENTENCE)->count(),
            ],
        ]);
    }

    public function storeTopic(Request $request): RedirectResponse
    {
        $data = $request->validate(['topic' => ['required', 'string', 'max:80']], ['topic.required' => 'Write the name of the topic.']);

        $topic = $this->material->addTopic($data['topic']);
        AdminAction::recordPractice($request->user(), 'added_topic', $topic->name);

        return redirect()->route('admin.practice')->with('status', $topic->name.' added. It waits for an expert.');
    }

    public function recordExpert(Request $request, PracticeTopic $topic): RedirectResponse
    {
        $data = $request->validate([
            'chosen_by' => ['required', 'string', 'max:120'],
            'chosen_role' => ['required', 'string', 'max:60'],
            'chosen_on' => ['required', 'string', 'max:10'],
        ], ['chosen_by.required' => "Write the expert's name (letters, up to 80 long).", 'chosen_role.required' => "Pick the expert's role from the list.", 'chosen_on.required' => 'Pick the date you asked the expert.']);

        $this->material->recordExpert($topic, $data['chosen_by'], $data['chosen_role'], $data['chosen_on']);
        AdminAction::recordPractice($request->user(), 'recorded_expert', $topic->name, $topic->fresh()->statusLine());

        return redirect()->route('admin.practice')->with('status', $topic->name.' is confirmed with '.$topic->fresh()->chosen_by.'.');
    }

    public function storeStarter(Request $request, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, [PracticeItem::WORD, PracticeItem::SENTENCE], true), 404);

        $data = $request->validate(['text' => ['required', 'string', 'max:200'], 'topic' => ['nullable', 'string', 'max:40']], ['text.required' => $kind === PracticeItem::WORD ? 'Type one word, then press Add.' : 'Type one sentence, then press Add.']);

        try {
            $item = $this->material->addStarter($kind, $data['text'], $data['topic'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // The service names the field "word" or "sentence"; this form calls it "text".
            throw \Illuminate\Validation\ValidationException::withMessages(['text_'.$kind => collect($e->errors())->flatten()->first()]);
        }
        AdminAction::recordPractice($request->user(), 'added_starter', $item->text, ucfirst($kind).', level '.$item->level);

        return redirect()->route('admin.practice', ['tab' => $kind === PracticeItem::WORD ? 'words' : 'sentences'])->with('status', 'Added to the starter set, Level '.$item->level.'.');
    }

    public function destroyStarter(Request $request, PracticeItem $item): RedirectResponse
    {
        $label = $item->text;
        $kind = $item->kind;
        $level = $item->level;

        $this->material->removeStarter($item);
        AdminAction::recordPractice($request->user(), 'removed_starter', $label, ucfirst($kind).', level '.$level);

        return redirect()->route('admin.practice', ['tab' => $kind === PracticeItem::WORD ? 'words' : 'sentences'])->with('status', 'Removed from the starter set.');
    }

    public function starterTopic(Request $request, PracticeItem $item): RedirectResponse
    {
        // "present" (it may be empty, which means no topic): a request that leaves the field out is refused instead of clearing the topic.
        $data = $request->validate(['topic' => ['present', 'nullable', 'string', 'max:40']]);
        $topicKey = $data['topic'] ?? null;

        $this->material->setTopic($item, $topicKey);
        AdminAction::recordPractice($request->user(), 'changed_starter_topic', $item->text, $topicKey !== null ? 'Now in '.(PracticeTopic::nameOf($topicKey) ?? $topicKey) : 'Now in no topic');

        return redirect()->route('admin.practice', ['tab' => 'words'])->with('status', 'Topic saved.');
    }
}
