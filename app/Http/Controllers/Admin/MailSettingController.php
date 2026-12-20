<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\MailSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class MailSettingController extends Controller
{
    public function edit()
    {
        return view('admin.mail-settings.edit', ['s' => MailSettings::all(), 'driver' => config('mail.default')]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'host' => ['required_if:enabled,1', 'nullable', 'string', 'max:190'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', 'in:tls,ssl,none'],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
            'clear_password' => ['nullable', 'boolean'],
            'from_address' => ['required_if:enabled,1', 'nullable', 'email', 'max:190'],
            'from_name' => ['nullable', 'string', 'max:120'],
        ]);
        $d['enabled'] = $request->boolean('enabled');
        MailSettings::save($d);

        return back()->with('success', $d['enabled'] ? 'Mail settings saved. Send a test mail to check them.' : 'Mail settings saved, but they are switched off, so the server\'s own mail setting is still used.');
    }

    public function test(Request $request)
    {
        $d = $request->validate(['test_to' => ['required', 'email', 'max:190']]);
        MailSettings::apply();

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return back()->withInput()->with('error', 'No test mail was sent: mail is not connected. Tick "Use these settings", fill the SMTP details, save, and try again.');
        }

        try {
            Mail::raw('This is a test mail from HAPL Threadloop. Your mail settings are working.', fn ($m) => $m->to($d['test_to'])->subject('Test mail - HAPL Threadloop'));
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'The test mail failed: '.mb_substr($e->getMessage(), 0, 300));
        }

        return back()->with('success', 'Test mail sent to '.$d['test_to'].'. Please check that inbox (and the spam folder).');
    }
}
