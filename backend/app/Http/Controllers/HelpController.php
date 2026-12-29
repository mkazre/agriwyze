<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\HelpMessage;
use App\Services\Guide;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Help;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class HelpController extends Controller
{
    /** The written explanation for one instruction. */
    public function show(Request $request)
    {
        $text = $request->validate(['text' => 'required|string|max:3000'])['text'];
        $key = Help::find($text);

        return ['topic' => $key ? Help::topic($key) : null, 'chat' => app(Access::class)->has('help.chat')];
    }

    /** The same explanations for visitors to the website. The AI and tickets need an account. */
    public function explain(Request $request)
    {
        $key = Help::find($request->validate(['text' => 'required|string|max:3000'])['text']);

        return ['topic' => $key ? Help::topic($key) : null];
    }

    public function topics()
    {
        return ['topics' => Help::all()];
    }

    public function ask(Request $request, Guide $guide)
    {
        $d = $request->validate(['text' => 'required|string|max:3000', 'question' => 'required|string|max:1000', 'thread' => 'nullable|uuid', 'cycle' => ['nullable', CurrentFarm::owns(Cycle::class)]]);
        app(Access::class)->need('help_questions');
        $thread = $d['thread'] ?? (string) Str::uuid();
        $before = HelpMessage::where('thread', $thread)->where('user_id', $request->user()->id)->latest('id')->take(8)->get()->reverse()->values();
        set_time_limit(200);
        try {
            $answer = $guide->answer($before->first()->instruction ?? $d['text'], $d['question'], $before, isset($d['cycle']) ? (int) $d['cycle'] : null);
        } catch (RuntimeException $e) {
            // No answer: the person can still reach us.
            return response()->json(['message' => $e->getMessage(), 'ticket' => true], 503);
        }
        HelpMessage::create(['user_id' => $request->user()->id, 'thread' => $thread, 'instruction' => $d['text'], 'question' => $d['question'], 'answer' => $answer['answer']]);

        return ['answer' => $answer['answer'], 'ticket' => $answer['needs_person'], 'thread' => $thread];
    }
}
