<?php

namespace App\Services;

use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Models\ExportPoLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Saves an export PO with its lines and records what changed. */
class ExportPos
{
    private const HEADER = [
        'po_no' => 'PO no', 'contract_no' => 'Contract no', 'season' => 'Season', 'po_date' => 'PO date',
        'buyer_version' => 'Buyer version', 'currency' => 'Currency', 'status' => 'Status', 'remarks' => 'Remarks',
    ];

    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     */
    public function save(ExportPo $po, array $header, array $lines, User $user, ?ExportPoFile $file = null, ?string $reason = null): ExportPo
    {
        return DB::transaction(function () use ($po, $header, $lines, $user, $file, $reason) {
            $isNew = ! $po->exists;
            $before = $isNew ? [] : $this->snapshot($po->load('lines'));

            $po->fill($header + ['updated_by' => $user->id]);
            if ($isNew) {
                $po->created_by = $user->id;
            }
            $po->save();

            $po->lines()->delete();
            $po->lines()->createMany(array_map(fn ($line, $i) => $line + ['position' => $i], $lines, array_keys($lines)));
            $po->load('lines');

            if ($file) {
                $po->files()->syncWithoutDetaching([$file->id]);
            }

            $changes = $isNew ? [] : $this->diff($before, $this->snapshot($po));
            if ($isNew || $changes !== []) {
                $po->logs()->create([
                    'user_id' => $user->id, 'action' => $isNew ? 'created' : 'changed',
                    'reason' => $reason, 'changes' => $changes,
                ]);
            }

            return $po;
        });
    }

    /** Put a (revised) PDF on a PO that is already entered. */
    public function attach(ExportPo $po, ExportPoFile $file, User $user): void
    {
        $result = $po->files()->syncWithoutDetaching([$file->id]);

        if ($result['attached'] !== []) {
            $po->logs()->create(['user_id' => $user->id, 'action' => 'file', 'changes' => [['field' => 'PDF', 'old' => null, 'new' => $file->original_name]]]);
        }
    }

    /** Take a PDF off a PO. The PDF itself is kept under PO PDFs. */
    public function detach(ExportPo $po, ExportPoFile $file, User $user): void
    {
        if ($po->files()->detach($file->id) > 0) {
            $po->logs()->create(['user_id' => $user->id, 'action' => 'file_removed', 'changes' => [['field' => 'PDF', 'old' => $file->original_name, 'new' => null]]]);
        }
    }

    /** Every value under a label a person can read. @return array<string, ?string> */
    private function snapshot(ExportPo $po): array
    {
        $out = [];
        foreach (self::HEADER as $key => $label) {
            $out[$label] = match ($key) {
                'po_date' => $po->po_date?->dmy(),
                'status' => $po->statusLabel(),
                default => $this->text($po->{$key}),
            };
        }
        $out['Total qty'] = (string) $po->totalQty();

        $seen = [];
        foreach ($po->lines as $line) {
            $name = implode(' / ', array_filter([$line->item_no, $line->style_no, $line->color, $line->destination], fn ($v) => $v !== null && $v !== ''));
            $seen[$name] = ($seen[$name] ?? 0) + 1;
            $name .= $seen[$name] > 1 ? ' #' . $seen[$name] : '';

            $out[$name . ': Style name'] = $this->text($line->style_name);
            $out[$name . ': IHOD'] = $line->ihod?->dmy();
            $out[$name . ': Ship mode'] = $line->shipModeLabel();
            $out[$name . ': Price'] = $line->unit_price === null ? null : rtrim(rtrim((string) $line->unit_price, '0'), '.');
            $out[$name . ': Qty'] = (string) $line->qty;
            foreach ($line->sizes ?? [] as $size) {
                $out[$name . ': Size ' . $size['size']] = (string) $size['qty'];
            }
        }

        return $out;
    }

    /** @return list<array{field: string, old: ?string, new: ?string}> */
    private function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (array_keys($before + $after) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if ($old !== $new) {
                $changes[] = ['field' => (string) $field, 'old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
