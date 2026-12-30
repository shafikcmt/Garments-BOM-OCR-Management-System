<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ReceivingPoSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin > Requisition Setup > Receiving PO Rules. */
class ReceivingPoSettingController extends Controller
{
    public function edit()
    {
        $rules = ReceivingPoSettings::all();

        return view('admin.receiving-po-rules.edit', [
            'rules' => $rules,
            // Active users, plus anyone already chosen who has since been deactivated.
            'users' => User::query()->where('status', 1)
                ->orWhereIn('id', array_merge($rules['no_po_users'], $rules['change_po_users']))
                ->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function update(Request $request)
    {
        $who = ['required', Rule::in([ReceivingPoSettings::WHO_ALL, ReceivingPoSettings::WHO_SELECTED])];

        $data = $request->validate([
            'required' => ['required', 'boolean'],
            'no_po_who' => $who,
            'no_po_users' => ['nullable', 'array'],
            'no_po_users.*' => ['integer', 'exists:users,id'],
            'change_po_who' => $who,
            'change_po_users' => ['nullable', 'array'],
            'change_po_users.*' => ['integer', 'exists:users,id'],
        ]);

        ReceivingPoSettings::save($data);

        return redirect()->route('admin.receiving-po-rules.edit')->with('success', 'Receiving PO rules saved.');
    }
}
