<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\GsPoTermPreset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Save, default and remove the wordings offered on the Internal PO edit screen. JSON, so the open form keeps what was typed. */
class PoTermPresetController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->allow($request);

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(GsPoTermPreset::KINDS))],
            'body' => ['required', 'string', 'max:1500'],
            'make_default' => ['nullable', 'boolean'],
        ]);

        $lines = collect(preg_split('/\r\n|\r|\n/', $data['body']))->map(fn ($l) => trim((string) $l))->filter()->values();
        $max = GsPoTermPreset::KINDS[$data['kind']][1];

        if ($lines->isEmpty()) {
            return response()->json(['message' => 'Type the wording first.'], 422);
        }
        if ($lines->count() > $max) {
            return response()->json(['message' => 'This box holds up to '.$max.' line(s).'], 422);
        }

        $body = $lines->implode("\n");
        $preset = GsPoTermPreset::firstOrCreate(
            ['kind' => $data['kind'], 'body' => $body],
            ['created_by' => $request->user()->id]
        );

        if ($request->boolean('make_default')) {
            $this->setDefault($preset);
        }

        return $this->respond($data['kind'], $preset->id, $preset->wasRecentlyCreated ? 'Saved to the list.' : 'Already in the list.');
    }

    public function makeDefault(Request $request, GsPoTermPreset $preset): JsonResponse
    {
        $this->allow($request);
        $this->setDefault($preset);

        return $this->respond($preset->kind, $preset->id, 'Set as default.');
    }

    public function destroy(Request $request, GsPoTermPreset $preset): JsonResponse
    {
        $this->allow($request);
        $kind = $preset->kind;
        $preset->delete();

        return $this->respond($kind, null, 'Removed from the list.');
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->can('store.purchase_po.create'), 403);
    }

    private function setDefault(GsPoTermPreset $preset): void
    {
        GsPoTermPreset::where('kind', $preset->kind)->update(['is_default' => false]);
        $preset->forceFill(['is_default' => true])->save();
    }

    private function respond(string $kind, ?int $selected, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'kind' => $kind,
            'selected' => $selected,
            'presets' => GsPoTermPreset::grouped()[$kind],
        ]);
    }
}
