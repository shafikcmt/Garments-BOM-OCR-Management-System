<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Models\MaterialCategory;
use App\Models\MaterialItemApprover;
use App\Models\MaterialItemType;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Item Types and Categories of the Production Item Master (the list the Store team verifies). */
class ProductionItemSetupController extends Controller
{
    public function index()
    {
        $types = MaterialItemType::with(['categories' => fn ($q) => $q->withCount('items')])->withCount('items')->orderBy('sort_order')->get();

        return view('production-items.setup', [
            'types' => $types,
            'approvers' => MaterialItemApprover::with(['user:id,name,email', 'type:id,name'])->where('is_active', true)->get(),
            'users' => User::where('status', 1)->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function storeType(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'alpha', 'min:2', 'max:5', 'unique:material_item_types,code'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        MaterialItemType::create(['code' => strtoupper($data['code']), 'name' => $data['name'], 'description' => $data['description'] ?? null,
            'sort_order' => (int) MaterialItemType::max('sort_order') + 1]);

        return back()->with('success', 'Item type added.');
    }

    public function updateType(Request $request, MaterialItemType $type)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $type->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Item type updated.');
    }

    public function storeCategory(Request $request)
    {
        $data = $this->validated($request);
        $type = MaterialItemType::findOrFail((int) $request->input('item_type_id'));
        MaterialCategory::create($data + ['item_type_id' => $type->id, 'sort_order' => (int) MaterialCategory::max('sort_order') + 1]);

        return back()->with('success', 'Category added to ' . $type->name . '.');
    }

    public function updateCategory(Request $request, MaterialCategory $category)
    {
        $data = $this->validated($request, $category);
        // The short code sits inside every item code, so it is fixed once an item exists.
        if ($category->items()->exists()) {
            unset($data['short_code']);
        }
        $category->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Category updated.');
    }

    public function storeApprover(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'item_type_id' => ['nullable', 'integer', 'exists:material_item_types,id'],
        ], ['user_id.required' => 'Choose the user.']);
        $typeId = $data['item_type_id'] ?? null;

        if (MaterialItemApprover::where('user_id', $data['user_id'])->where('item_type_id', $typeId)->where('is_active', true)->exists()) {
            return back()->withErrors(['user_id' => 'This user is already an approver for that choice.']);
        }
        MaterialItemApprover::create(['user_id' => $data['user_id'], 'item_type_id' => $typeId, 'created_by' => $request->user()->id]);

        return back()->with('success', 'Approver added. New items now wait for approval.');
    }

    public function destroyApprover(MaterialItemApprover $approver)
    {
        $approver->delete();

        return back()->with('success', 'Approver removed.' . (MaterialItemApprover::where('is_active', true)->exists() ? '' : ' Nobody is left, so new items need no approval.'));
    }

    private function validated(Request $request, ?MaterialCategory $category = null): array
    {
        $request->validate([
            'item_type_id' => [$category ? 'nullable' : 'required', 'integer', 'exists:material_item_types,id'],
            'name' => ['required', 'string', 'max:80'],
            'short_code' => ['required', 'regex:/^[A-Za-z0-9]{2,6}$/', Rule::unique('material_categories', 'short_code')->ignore($category?->id)],
            'default_uom' => ['nullable', 'string', 'max:20'],
            'examples' => ['nullable', 'string', 'max:255'],
            'fields' => ['nullable', 'array', 'max:12'],
            'fields.*.label' => ['nullable', 'string', 'max:60'],
        ], ['short_code.regex' => 'The short code is 2 to 6 letters or numbers.']);

        $existing = collect($category?->fields() ?? [])->pluck('key')->all();
        $used = [];
        $fields = [];
        foreach ((array) $request->input('fields', []) as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            $key = in_array($key, $existing, true) ? $key : Str::slug($label, '_');
            for ($i = 2; in_array($key, $used, true); $i++) {
                $key = Str::slug($label, '_') . '_' . $i;
            }
            $used[] = $key;
            $fields[] = ['key' => $key, 'label' => $label];
        }

        return [
            'name' => trim($request->input('name')),
            'short_code' => strtoupper($request->input('short_code')),
            'default_uom' => trim((string) $request->input('default_uom')) ?: null,
            'examples' => trim((string) $request->input('examples')) ?: null,
            'spec_fields' => $fields,
        ];
    }
}
