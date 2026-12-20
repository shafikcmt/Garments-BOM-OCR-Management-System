<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\ProductionMailRecipient as R;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Who receives the daily production summary mail, and when it goes out. */
class ProductionMailController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $type = $request->query('type');
        $status = $request->query('status');

        $rows = R::query()->where('report_type', R::REPORT)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereLike('email', "%{$q}%")->orWhereLike('name', "%{$q}%")))
            ->when(array_key_exists((string) $type, R::TYPES), fn ($w) => $w->where('recipient_type', $type))
            ->when($status === 'active', fn ($w) => $w->where('is_active', true))
            ->when($status === 'inactive', fn ($w) => $w->where('is_active', false))
            ->orderBy('email')->get();

        $listed = R::where('report_type', R::REPORT)->pluck('email')->map(fn ($e) => strtolower($e))->all();
        $users = User::where('status', 1)->whereNotNull('email')->orderBy('name')->get(['id', 'name', 'email'])
            ->reject(fn ($u) => in_array(strtolower($u->email), $listed, true))->values();

        return view('production-reports.mail', [
            'rows' => $rows, 'users' => $users, 'types' => R::TYPES,
            'filters' => ['q' => $q, 'type' => $type, 'status' => $status],
            'counts' => ['active' => R::active()->count(), 'total' => R::where('report_type', R::REPORT)->count()],
            'sendTime' => $this->sendTime(), 'enabled' => AppSetting::get('production_mail.enabled', '1') === '1',
            'lastSent' => AppSetting::get('production_mail.last_sent'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'recipient_type' => ['required', Rule::in(array_keys(R::TYPES))],
            'emails' => ['nullable', 'string', 'max:5000'],
            'user_ids' => ['nullable', 'array'], 'user_ids.*' => ['integer'],
        ]);

        $added = $skipped = 0;
        $invalid = [];
        $candidates = [];

        foreach (preg_split('/[\s,;]+/', (string) ($data['emails'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $e) {
            $e = strtolower(trim($e));
            filter_var($e, FILTER_VALIDATE_EMAIL) ? $candidates[$e] = null : $invalid[] = $e;
        }
        foreach (User::whereIn('id', $data['user_ids'] ?? [])->whereNotNull('email')->get(['id', 'name', 'email']) as $u) {
            $candidates[strtolower($u->email)] = $u;
        }

        foreach ($candidates as $email => $user) {
            $user ??= User::whereLike('email', $email)->first(['id', 'name', 'email']);
            $row = R::firstOrCreate(
                ['email' => $email, 'report_type' => R::REPORT],
                ['name' => $user?->name, 'user_id' => $user?->id, 'recipient_type' => $data['recipient_type'], 'is_active' => true, 'created_by' => $request->user()->id],
            );
            $row->wasRecentlyCreated ? $added++ : $skipped++;
        }

        $msg = "Added {$added} recipient(s)."
            .($skipped ? " {$skipped} already in the list." : '')
            .($invalid ? ' Not a valid email: '.implode(', ', array_slice($invalid, 0, 5)).'.' : '');

        return back()->with($added || ! $invalid ? 'success' : 'error', $added || $skipped || $invalid ? $msg : 'Type at least one email or pick a user.');
    }

    public function update(Request $request, R $recipient)
    {
        $data = $request->validate([
            'recipient_type' => ['nullable', Rule::in(array_keys(R::TYPES))],
            'is_active' => ['nullable', 'boolean'],
            'remove' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['remove'])) {
            $recipient->delete();

            return back()->with('success', $recipient->email.' was removed from the list.');
        }

        $recipient->update(array_filter(['recipient_type' => $data['recipient_type'] ?? null, 'is_active' => $data['is_active'] ?? null], fn ($v) => $v !== null));

        return back()->with('success', 'Saved '.$recipient->email.'.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['activate', 'deactivate', 'remove', 'to', 'cc', 'bcc'])],
        ], ['ids.required' => 'Tick at least one recipient first.']);

        $q = R::whereIn('id', $data['ids'])->where('report_type', R::REPORT);
        $n = (clone $q)->count();

        match ($data['action']) {
            'activate' => $q->update(['is_active' => true]),
            'deactivate' => $q->update(['is_active' => false]),
            'remove' => $q->delete(),
            default => $q->update(['recipient_type' => $data['action']]),
        };

        return back()->with('success', "{$n} recipient(s) updated.");
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['send_time' => ['required', 'date_format:H:i']]);

        AppSetting::put('production_mail.send_time', $data['send_time']);
        AppSetting::put('production_mail.enabled', $request->boolean('enabled') ? '1' : '0');

        return back()->with('success', $request->boolean('enabled')
            ? 'The summary mail will go out every day at '.$data['send_time'].'.'
            : 'Daily sending is switched off. "Send summary mail now" still works.');
    }

    private function sendTime(): string
    {
        $t = (string) AppSetting::get('production_mail.send_time', '19:30');

        return preg_match('/^\d{2}:\d{2}$/', $t) ? $t : '19:30';
    }
}
