<?php

namespace App\Http\Controllers;

use App\Jobs\SendFarmMail;
use App\Mail\FarmMail;
use App\Models\Farm;
use App\Services\Updates;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Postman;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/** Each person chooses, for each farm, which emails come and when. */
class EmailsController extends Controller
{
    public function __construct(private CurrentFarm $at) {}

    private function mine(Request $r)
    {
        return DB::table('farm_user')->where(['farm_id' => $this->at->id(), 'user_id' => $r->user()->id]);
    }

    public function index(Request $request)
    {
        return view('admin.emails', ['kinds' => collect(Updates::KINDS)->filter(fn ($k, $kind) => app(Access::class)->has("mail.$kind")), 'my' => $this->mine($request)->first() ?? abort(404), 'farm' => $this->at->farm, 'owner' => $this->at->allows('settings'), 'on' => Postman::ready()]);
    }

    public function save(Request $request)
    {
        $d = $request->validate(['mail_at' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'timezone' => ['nullable', Rule::in(timezone_identifiers_list())]]);
        $set = ['mail_at' => $d['mail_at']];
        foreach (array_keys(Updates::KINDS) as $kind) {
            if (app(Access::class)->has("mail.$kind")) {
                $set["mail_$kind"] = $request->boolean("mail_$kind");
            }
        }
        $this->mine($request)->update($set);
        if (! empty($d['timezone']) && $this->at->allows('settings')) {
            $this->at->farm->update(['timezone' => $d['timezone']]);
        }

        return back()->with('ok', 'Saved. This is only for you, and only for '.$this->at->farm->name.'.');
    }

    /** Shows what an email looks like today, by sending it. */
    public function sample(Request $request, Updates $updates)
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(['daily', 'weekly'])]])['kind'];
        if (! $data = $updates->make($this->at->farm, $request->user(), $kind)) {
            return back()->withErrors(['kind' => 'There is nothing to tell yet. Start a batch or add a job first.']);
        }
        if (! Postman::ready()) {
            return back()->withErrors(['kind' => 'Emails are not switched on yet. Please try again later.']);
        }
        try {
            Mail::to($request->user()->email, $request->user()->name)->send(new FarmMail($this->at->farm, $request->user(), $kind, $data));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['kind' => 'The email could not be sent just now. Please try again later.']);
        }

        return back()->with('ok', 'Sent to '.$request->user()->email.'. If you do not see it, look in your spam folder and mark it as safe.');
    }

    /** From the foot of an email. Works without signing in, because the link is signed for one person, one farm and one kind. */
    public function stop(Request $request, int $farm, int $user, string $kind)
    {
        abort_unless(isset(Updates::KINDS[$kind]), 404);
        $row = DB::table('farm_user')->where(['farm_id' => $farm, 'user_id' => $user]);
        if ($request->isMethod('POST')) {
            $row->update(["mail_$kind" => $request->boolean('again')]);
        }

        return view('site.email-stop', ['kind' => $kind, 'name' => Updates::KINDS[$kind][0], 'farm' => Farm::find($farm)?->name, 'on' => (bool) (clone $row)->value("mail_$kind"), 'asked' => $request->isMethod('POST')]);
    }

    /** A link in an email opens the farm it is about. */
    public function go(Request $request, int $farm)
    {
        $to = (string) $request->query('to', '/admin');
        abort_unless(preg_match('~^/admin(/[\w/-]*)?$~', $to), 404);
        $farm = $request->user()->farms()->findOrFail($farm);
        $request->session()->put('farm_id', $farm->id);

        return redirect($to);
    }
}
