<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\ProductionMailRecipient as R;
use App\Models\ProductionResponsible;
use App\Models\User;
use App\Support\ProductionFloors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Who receives the daily production summary mail, when it goes out, and who is responsible for which lines in it. */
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

        $people = ProductionResponsible::ordered();
        $lines = range(1, max(array_column(ProductionFloors::MAP, 'to')));

        return view('production-reports.mail', [
            'people' => $people, 'maxPeople' => ProductionResponsible::MAX_ROWS,
            'uncovered' => array_values(array_filter($lines, fn ($l) => ! $people->contains(fn ($p) => $p->covers($l)))),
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

    /** Saves the whole PM / Head list at once: what is on the screen replaces what was stored. */
    public function responsibles(Request $request)
    {
        // A row left completely empty is not a mistake, it is just not used.
        $request->merge(['people' => collect((array) $request->input('people', []))->filter(fn ($r) => is_array($r) && trim(implode('', array_filter($r, 'is_scalar'))) !== '')->values()->all()]);

        $rows = $request->validateWithBag('people', [
            'people' => ['present', 'array', 'max:'.ProductionResponsible::MAX_ROWS],
            'people.*.from_line' => ['required', 'integer', 'between:1,99'],
            'people.*.to_line' => ['required', 'integer', 'between:1,99', 'gte:people.*.from_line'],
            'people.*.pm_name' => ['required', 'string', 'max:60'],
            'people.*.head_name' => ['nullable', 'string', 'max:60'],
        ], [
            'people.max' => 'You can add up to :max rows.',
            'people.*.to_line.gte' => 'In row :position, "To line" must be the same as "From line" or higher.',
            'people.*.*.required' => 'Row :position needs From line, To line and PM name.',
            'people.*.*.between' => 'In row :position, line numbers must be from 1 to 99.',
            'people.*.*.integer' => 'In row :position, line numbers must be whole numbers.',
            'people.*.*.max' => 'In row :position, a name can have up to 60 letters.',
        ])['people'];

        usort($rows, fn ($a, $b) => $a['from_line'] <=> $b['from_line']);
        foreach ($rows as $i => $r) {
            if ($i && $r['from_line'] <= $rows[$i - 1]['to_line']) {
                throw ValidationException::withMessages(['people' => "Line {$r['from_line']} is in two rows: {$rows[$i - 1]['pm_name']} and {$r['pm_name']}. One line can have only one PM."])->errorBag('people');
            }
        }

        if (ProductionResponsible::byHead(collect($rows)->map(fn ($r) => new ProductionResponsible($r)))->count() > ProductionResponsible::MAX_HEADS) {
            throw ValidationException::withMessages(['people' => 'The report has room for up to '.ProductionResponsible::MAX_HEADS.' different Heads.'])->errorBag('people');
        }

        DB::transaction(function () use ($rows) {
            ProductionResponsible::query()->delete();
            foreach ($rows as $r) {
                ProductionResponsible::create($r);
            }
        });

        return back()->with('success', $rows === [] ? 'The list is empty. The report will not show responsible persons.' : 'Responsible persons saved. The report shows them from now on.');
    }

    private function sendTime(): string
    {
        $t = (string) AppSetting::get('production_mail.send_time', '19:30');

        return preg_match('/^\d{2}:\d{2}$/', $t) ? $t : '19:30';
    }
}
