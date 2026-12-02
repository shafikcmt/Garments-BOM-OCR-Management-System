<?php

use App\Models\ExcelFile;
use App\Models\ExcelRow;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestItem;
use App\Models\SalesContract;
use App\Models\User;
use Spatie\Permission\Models\Role;

/** The Accounts payment tracker, its back-to-back dashboard and the SC/LC list. */
beforeEach(function () {
    $this->accountant = User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('account', 'web'));
    $this->file = ExcelFile::create(['file_name' => 'a.xlsx', 'original_file_name' => 'a.xlsx', 'file_path' => 'a', 'status' => 'processing', 'uploaded_by' => $this->accountant->id]);
    $this->n = 0;
});

function trkPra($test, string $status, float $amount, string $sc = 'HAPLHB/WI26/08', ?string $reference = null): PaymentRequest
{
    $n = ++$test->n;
    $pra = PaymentRequest::create(['request_no' => 'PRA-T' . $n, 'supplier_name' => 'Supplier ' . $n, 'status' => $status, 'total_pi_amount' => $amount,
        'created_by' => $test->accountant->id, 'buyer_name' => 'Hugo Boss', 'season_name' => 'WI26', 'data' => $reference ? ['payment_reference' => $reference] : null]);
    $row = ExcelRow::create(['excel_file_id' => $test->file->id, 'row_number' => $n]);
    PaymentRequestItem::create(['payment_request_id' => $pra->id, 'excel_file_id' => $test->file->id, 'excel_row_id' => $row->id, 'po_no' => 'PO' . $n,
        'pi_number' => 'PI-' . $n, 'pi_amount' => $amount, 'buyer_name' => 'Hugo Boss', 'season_name' => 'WI26', 'supplier_name' => 'Supplier ' . $n,
        'data' => ['sales_contract' => $sc]]);

    return $pra;
}

it('lists every prepared payment request, not drafts or cancelled ones', function () {
    trkPra($this, 'pending_check', 100);
    trkPra($this, 'approved', 200, reference: 'PV-9');
    trkPra($this, 'draft', 300);
    trkPra($this, 'cancelled', 400);

    $this->actingAs($this->accountant)->get(route('account.tracker'))
        ->assertOk()
        ->assertSee('PRA-T1')->assertSee('PRA-T2')
        ->assertDontSee('PRA-T3')->assertDontSee('PRA-T4')
        ->assertSee('Payment Done')->assertSee('Payment Pending');
});

it('filters the tracker by SC/LC and downloads the same rows as Excel', function () {
    trkPra($this, 'approved', 100, 'SC/ONE');
    trkPra($this, 'approved', 200, 'SC/TWO');

    $this->actingAs($this->accountant)->get(route('account.tracker', ['sc' => 'sc/one']))
        ->assertOk()->assertSee('PRA-T1')->assertDontSee('PRA-T2');

    $this->actingAs($this->accountant)->get(route('account.tracker.export'))->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('saves the payment details typed on the tracker, per payment request', function () {
    $pra = trkPra($this, 'approved', 100);

    $this->actingAs($this->accountant)->post(route('account.tracker.details'), ['details' => [
        $pra->id => ['payment_type' => 'LC', 'lc_open_date' => '2026-04-06', 'lc_commission' => '12.5', 'swift_charge' => '', 'remarks' => 'first'],
    ]])->assertRedirect();

    expect($pra->fresh()->data['account'])->toBe(['payment_type' => 'LC', 'lc_open_date' => '2026-04-06', 'lc_commission' => '12.5', 'remarks' => 'first']);

    $this->actingAs($this->accountant)->get(route('account.tracker'))->assertOk()->assertSee('first');
});

it('refuses a payment type outside the list', function () {
    $pra = trkPra($this, 'approved', 100);

    $this->actingAs($this->accountant)->post(route('account.tracker.details'), ['details' => [$pra->id => ['payment_type' => 'Bitcoin']]])
        ->assertSessionHasErrors();
});

it('imports SC/LC rows pasted from Excel and shows the limit on the dashboard', function () {
    trkPra($this, 'approved', 300, 'HAPLHB/WI26/08', 'PV-1');   // done
    trkPra($this, 'pending_check', 200, 'haplhb/wi26/08 ');     // pending, same SC written differently
    trkPra($this, 'approved', 50, 'UNKNOWN/SC');

    $paste = "Export LC/SC Number\tLC Date\tLast Shipment Date\tSC/LC Amount\tImporter\tBuyer\tSeason\tBTB %\n"
        . "HAPLHB/WI26/08\t2025-08-27\t2026-10-31\t1,000.00\tHugo Boss AG\tHugo Boss\tWI26\t0.55\n";

    $this->actingAs($this->accountant)->post(route('account.contracts.import'), ['pasted' => $paste])->assertRedirect();

    $contract = SalesContract::first();
    expect(SalesContract::count())->toBe(1)->and((float) $contract->btb_percent)->toBe(55.0)->and((float) $contract->amount)->toBe(1000.0);

    $this->actingAs($this->accountant)->get(route('account.b2b'))->assertOk()
        ->assertSee('HAPLHB/WI26/08')->assertSee('550.00')        // eligible = 1,000 x 55%
        ->assertSee('500.00')                                      // approved 300 + 200
        ->assertSee('UNKNOWN/SC');                                 // not in the list: shown apart

    $this->actingAs($this->accountant)->get(route('account.b2b.export'))->assertOk();
    $this->actingAs($this->accountant)->get(route('account.contracts.index'))->assertOk()->assertSee('HAPLHB/WI26/08');
});

it('lets Management look but not change', function () {
    $manager = User::factory()->create(['status' => 1])->assignRole(Role::findOrCreate('management', 'web'));
    $pra = trkPra($this, 'approved', 100);

    $this->actingAs($manager)->get(route('account.tracker'))->assertOk();
    $this->actingAs($manager)->get(route('account.b2b'))->assertOk();
    $this->actingAs($manager)->post(route('account.tracker.details'), ['details' => [$pra->id => ['remarks' => 'x']]])->assertForbidden();
    $this->actingAs($manager)->post(route('account.contracts.import'), ['pasted' => "A\t\t\t10"])->assertForbidden();
});
