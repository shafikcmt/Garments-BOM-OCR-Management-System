<?php

use App\Models\BookingPo;
use App\Models\Buyer;
use App\Models\ExcelCell;
use App\Models\ExcelFile;
use App\Models\ExcelFileChangeLog;
use App\Models\ExcelHeader;
use App\Models\ExcelRow;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\BookingPoSourceService;
use App\Services\SupplyChainWorkspaceSync;
use App\Support\BuyerScope;
use Spatie\Permission\Models\Role;

/**
 * The Billed / Free choice made while creating a PRA is saved to the Workspace's
 * PP Qty Free column, so the Workspace PI Amount equals the PRA amount.
 *
 * The figures are the reported PO: 258 and 41 ordered, 10 PP each, rate 0.44.
 * Free = 113.52 + 18.04 = 131.56, billed = 117.92 + 22.44 = 140.36.
 */
beforeEach(function () {
    $supply = Role::findOrCreate('supply_chain', 'web');
    $this->ids = [];

    foreach (['buyer_name', 'style_name', 'vendor_name', 'material_po_number', 'material_pi_number', 'materials_ordered',
        'pp_qty', 'pp_qty_free', 'pi_rate', 'pi_amount', 'pi_status', 'payment_status', 'material_order_status'] as $i => $key) {
        $this->ids[$key] = ExcelHeader::firstOrCreate(['header_key' => $key], [
            'header_name' => ucwords(str_replace('_', ' ', $key)), 'owner_role_id' => $supply->id,
            'position' => $i + 1, 'field_type' => 'text', 'is_active' => true,
        ])->id;
    }

    $buyer = Buyer::create(['buyer_name' => 'Macys']);
    $this->user = User::factory()->create(['buyer_scope_mode' => BuyerScope::MODE_SPECIFIC]);
    $this->user->assignRole($supply);
    $this->user->buyers()->sync([$buyer->id]);

    $file = ExcelFile::create([
        'file_name' => 'bom.xlsx', 'original_file_name' => 'bom.xlsx', 'file_path' => 'bom.xlsx',
        'uploaded_by' => $this->user->id, 'buyer_id' => $buyer->id, 'total_rows' => 2,
    ]);

    $this->rows = collect([258, 41])->map(function ($qty, $i) use ($file) {
        $row = ExcelRow::create(['excel_file_id' => $file->id, 'row_number' => $i + 1]);
        foreach (['buyer_name' => 'Macys', 'style_name' => 'S' . $i, 'vendor_name' => 'KB', 'material_po_number' => 'MXSU270012',
            'material_pi_number' => 'KBIL/1089', 'materials_ordered' => $qty, 'pp_qty' => '10 yds', 'pi_rate' => '.440'] as $key => $value) {
            ExcelCell::create(['row_id' => $row->id, 'header_id' => $this->ids[$key], 'value' => (string) $value]);
        }

        return $row;
    });

    $this->po = BookingPo::create([
        'excel_file_id' => $file->id, 'excel_row_id' => $this->rows[0]->id, 'po_no' => 'MXSU270012',
        'buyer_name' => 'Macys', 'vendor_name' => 'KB', 'generated_at' => now(), 'status' => 'completed', 'completed_at' => now(),
    ]);

    $this->cells = fn (string $key) => $this->rows
        ->map(fn ($row) => ExcelCell::where(['row_id' => $row->id, 'header_id' => $this->ids[$key]])->value('value'))->all();
    $this->choose = fn (string $value) => $this->rows
        ->mapWithKeys(fn ($row) => [$this->po->id . '-' . $row->id => $value])->all();
    $this->createPra = function (array $choices) {
        $this->actingAs($this->user)->post(route('supply_chain.payment_requests.store'), [
            'booking_po_ids' => [$this->po->id], 'pp_free' => $choices,
        ])->assertSessionHas('success');
        app(SupplyChainWorkspaceSync::class)->flush();

        return PaymentRequest::latest('id')->first();
    };
});

it('raises the Workspace PI Amount to the PRA amount when PP Qty is billed', function () {
    $pra = ($this->createPra)(($this->choose)('0'));

    expect((float) $pra->total_pi_amount)->toEqualWithDelta(140.36, 0.0001)
        ->and(($this->cells)('pp_qty_free'))->toBe(['No', 'No'])
        ->and(array_map('floatval', ($this->cells)('pi_amount')))->toBe([117.92, 22.44])
        ->and(ExcelFileChangeLog::where('excel_header_id', $this->ids['pp_qty_free'])->count())->toBe(2);
});

it('changes only the line that is billed', function () {
    $pra = ($this->createPra)([$this->po->id . '-' . $this->rows[0]->id => '0', $this->po->id . '-' . $this->rows[1]->id => '1']);

    expect((float) $pra->total_pi_amount)->toEqualWithDelta(135.96, 0.0001)
        ->and(($this->cells)('pp_qty_free'))->toBe(['No', null])
        ->and(array_map('floatval', ($this->cells)('pi_amount')))->toBe([117.92, 18.04]);
});

it('brings the Workspace PI Amount back down when a billed line is made free', function () {
    foreach ($this->rows as $row) {
        ExcelCell::create(['row_id' => $row->id, 'header_id' => $this->ids['pp_qty_free'], 'value' => 'No']);
    }

    $pra = ($this->createPra)(($this->choose)('1'));

    expect((float) $pra->total_pi_amount)->toEqualWithDelta(131.56, 0.0001)
        ->and(($this->cells)('pp_qty_free'))->toBe(['Yes', 'Yes'])
        ->and(array_map('floatval', ($this->cells)('pi_amount')))->toBe([113.52, 18.04]);
});

it('does not touch the Workspace choice on a preview', function () {
    $this->actingAs($this->user)->get(route('supply_chain.payment_requests.preview', [
        'booking_po_ids' => [$this->po->id], 'pp_free' => ($this->choose)('0'),
    ]))->assertOk()->assertSee('140.36');

    expect(($this->cells)('pp_qty_free'))->toBe([null, null])
        ->and(array_map('floatval', ($this->cells)('pi_amount')))->toBe([113.52, 18.04]);
});

it('reads a No in PP Qty Free as billed', function () {
    ExcelCell::create(['row_id' => $this->rows[0]->id, 'header_id' => $this->ids['pp_qty_free'], 'value' => 'No']);

    $lines = app(BookingPoSourceService::class)->paymentSnapshotLines($this->po->fresh());

    expect(array_column($lines, 'pp_free'))->toBe([false, true]);
});

it('cuts a re-priced line to the row decimals like the Workspace', function () {
    $this->rows[0]->forceFill(['pi_decimals' => 3])->save();
    ExcelCell::where(['row_id' => $this->rows[0]->id, 'header_id' => $this->ids['pi_rate']])->update(['value' => '0.33333']);

    $pra = ($this->createPra)(($this->choose)('0'));

    // 268 x 0.33333 = 89.33244 cut to 89.332; the second line stays at two decimals.
    expect(array_map('floatval', ($this->cells)('pi_amount')))->toBe([89.332, 22.44])
        ->and((float) $pra->total_pi_amount)->toEqualWithDelta(111.772, 0.0001);
});
