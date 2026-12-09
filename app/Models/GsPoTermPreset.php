<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** A saved wording for one box of the Internal PO (see the edit screen). */
class GsPoTermPreset extends Model
{
    /** kind => [label shown on the screen, up to how many lines the box holds] */
    public const KINDS = [
        'payment' => ['Mode / terms of payment', 5],
        'delivery' => ['Terms of delivery', 5],
        'remark' => ['Remarks', 10],
        'dispatch' => ['Dispatched through', 1],
        'destination' => ['Destination', 1],
    ];

    protected $table = 'gs_po_term_presets';

    protected $fillable = ['kind', 'body', 'is_default', 'created_by'];

    protected $casts = ['is_default' => 'boolean'];

    /** The default wording for a kind, or null when none is marked (or the table is not there yet). */
    public static function defaultBody(string $kind): ?string
    {
        if (! Schema::hasTable('gs_po_term_presets')) {
            return null;
        }

        return static::query()->where('kind', $kind)->where('is_default', true)->value('body');
    }

    /** @return array<string, list<array{id: int, body: string, is_default: bool}>> */
    public static function grouped(): array
    {
        $out = array_fill_keys(array_keys(self::KINDS), []);

        if (! Schema::hasTable('gs_po_term_presets')) {
            return $out;
        }

        foreach (static::query()->orderByDesc('is_default')->orderBy('body')->get() as $p) {
            $out[$p->kind][] = ['id' => $p->id, 'body' => $p->body, 'is_default' => $p->is_default];
        }

        return $out;
    }
}
