<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\SmsTemplate;
use App\Services\Sms\AutoReminders;
use App\Services\Sms\MshastraGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SMS > Reminders: when the automatic SMS go out, the wording of each one, and whether it
 * is sent at all. Also lets staff preview or run today's reminders by hand.
 */
class SmsTemplateController extends Controller
{
    public function index(Request $request, MshastraGateway $sms): View
    {
        $templates = collect(array_keys(SmsTemplate::DEFAULTS))->mapWithKeys(fn ($key) => [$key => SmsTemplate::for($key)]);
        $settings = AutoReminders::settings();

        // Phones show the list or one reminder; bigger screens show both, starting with the first.
        $editing = $templates->has($request->query('edit'));
        $current = $templates[$editing ? $request->query('edit') : $templates->keys()->first()];

        $samples = collect(SmsTemplate::PLACEHOLDERS)->map(fn ($p) => $p[1])->all();
        $parts = $templates->map(fn (SmsTemplate $t) => MshastraGateway::segments($t->render($samples)));

        $live = $sms->isLive();

        return view('sms.templates', compact('templates', 'settings', 'editing', 'current', 'samples', 'parts', 'live'));
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(SmsTemplate::DEFAULTS[$key]), 404);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:459'],
        ]);

        $template = SmsTemplate::for($key);
        $template->update([
            'body' => trim($request->boolean('reset') ? $template->defaultBody() : $data['body']),
            'updated_by' => auth()->id(),
        ]);

        session()->flash('alert-success', __(':name saved.', ['name' => $template->name()]));

        return redirect()->route('sms.templates', ['edit' => $key]);
    }

    /** Turn one reminder on or off, from its switch in the list or on its own page. */
    public function toggle(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(SmsTemplate::DEFAULTS[$key]), 404);

        $template = SmsTemplate::for($key);
        $template->update([
            'enabled' => $request->boolean('enabled'),
            'updated_by' => auth()->id(),
        ]);

        session()->flash('alert-success', $template->enabled
            ? __(':name is on.', ['name' => $template->name()])
            : __(':name is off.', ['name' => $template->name()]));

        return back();
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sms_days_before' => ['required', 'integer', 'min:1', 'max:14'],
            'sms_days_after' => ['required', 'integer', 'min:1', 'max:14'],
            'sms_summary_day' => ['required', 'integer', 'min:1', 'max:28'],
            'sms_unpaid_every' => ['required', 'integer', 'min:1', 'max:30'],
            'sms_send_time' => ['required', 'date_format:H:i'],
        ]);
        $data['sms_auto'] = $request->boolean('sms_auto') ? '1' : '0';

        foreach ($data as $name => $value) {
            $updated = Setting::where('name', $name)->update(['value' => (string) $value, 'updated_by' => auth()->id()]);

            if (! $updated && ! Setting::where('name', $name)->exists()) {
                // settings.id is not auto-increment, so give the next id by hand
                Setting::query()->insert([
                    'id' => (int) Setting::max('id') + 1,
                    'name' => $name,
                    'value' => (string) $value,
                    'updated_by' => auth()->id(),
                    'updated_at' => now(),
                ]);
            }
        }

        session()->flash('alert-success', __('Reminder settings saved.'));

        return redirect()->route('sms.templates');
    }

    /**
     * Run today's reminders now (dry run = show what would go out, send nothing).
     */
    public function run(Request $request, AutoReminders $reminders): RedirectResponse
    {
        $dryRun = $request->input('mode') !== 'send';
        $result = $reminders->run(null, $dryRun);

        if ($result['skipped_reason']) {
            session()->flash('alert-danger', __($result['skipped_reason']));

            return redirect()->route('sms.templates');
        }

        $summary = collect($result['counts'])->map(fn ($c, $key) => [
            'name' => __(SmsTemplate::DEFAULTS[$key][0] ?? $key),
            'count' => $c['sent'] + $c['test'],
            'failed' => $c['failed'],
            'skipped' => $c['skipped'],
        ])->values()->all();

        session()->flash('reminder_run', [
            'dry' => $dryRun,
            'summary' => $summary,
            'preview' => array_slice($result['preview'], 0, 50),
        ]);

        return redirect()->route('sms.templates');
    }
}
