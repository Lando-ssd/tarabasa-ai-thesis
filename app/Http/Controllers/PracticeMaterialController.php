<?php

namespace App\Http\Controllers;

use App\Models\PracticeItem;
use App\Services\PracticeMaterial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

/**
 * The Teacher's "Practice" page: the words and sentences the games use for their class. A Teacher adds their own, removes their own,
 * hides a starter item for their class and puts their own word in a topic. Thin: every rule lives in App\Services\PracticeMaterial,
 * which the phone's API calls as well.
 */
class PracticeMaterialController extends Controller
{
    public function __construct(private PracticeMaterial $material)
    {
    }

    public function index(Request $request): View
    {
        $teacher = $request->user()->teacher;
        $tab = in_array($request->query('tab'), ['words', 'sentences', 'topics'], true) ? $request->query('tab') : 'words';

        return view('teacher.practice', [
            'teacher' => $teacher,
            'tab' => $tab,
            'view' => $this->material->forTeacher($teacher),
            'topicOptions' => $this->material->topicOptions(),
        ]);
    }

    public function storeWord(Request $request): RedirectResponse
    {
        $data = $request->validate(['word' => ['required', 'string', 'max:40'], 'topic' => ['nullable', 'string', 'max:40']], ['word.required' => 'Type one word, then press Add.']);

        $item = $this->material->addWord($request->user()->teacher, $data['word'], $data['topic'] ?? null);

        return redirect()->route('teacher.practice.index', ['tab' => 'words'])->with('status', 'Added "'.$item->text.'" to Level '.$item->level.'. Games for your class can use it now.');
    }

    public function storeSentence(Request $request): RedirectResponse
    {
        $data = $request->validate(['sentence' => ['required', 'string', 'max:200']], ['sentence.required' => 'Type one sentence, then press Add.']);

        $item = $this->material->addSentence($request->user()->teacher, $data['sentence']);

        return redirect()->route('teacher.practice.index', ['tab' => 'sentences'])->with('status', 'Added to Level '.$item->level.'. Sentence Stars for your class can use it now.');
    }

    public function destroy(Request $request, PracticeItem $item): RedirectResponse
    {
        $this->material->remove($request->user()->teacher, $item);

        return redirect()->route('teacher.practice.index', ['tab' => $item->kind === PracticeItem::WORD ? 'words' : 'sentences'])->with('status', 'Removed.');
    }

    public function hide(Request $request, PracticeItem $item): RedirectResponse
    {
        $this->material->hide($request->user()->teacher, $item);

        return $this->backTo($item, 'Hidden for your class. Press it again to bring it back.');
    }

    public function unhide(Request $request, PracticeItem $item): RedirectResponse
    {
        $this->material->unhide($request->user()->teacher, $item);

        return $this->backTo($item, 'Brought back.');
    }

    public function topic(Request $request, PracticeItem $item): RedirectResponse
    {
        // "present": the field may be empty (no topic) but a request that leaves it out is refused instead of clearing the topic.
        $data = $request->validate(['topic' => ['present', 'nullable', 'string', 'max:40']]);

        $this->material->setTopic($item, $data['topic'] ?? null, $request->user()->teacher);

        return redirect()->route('teacher.practice.index', ['tab' => 'words'])->with('status', 'Topic saved.');
    }

    private function backTo(PracticeItem $item, string $message): RedirectResponse
    {
        return redirect()->route('teacher.practice.index', ['tab' => $item->kind === PracticeItem::WORD ? 'words' : 'sentences'])->with('status', $message);
    }
}
