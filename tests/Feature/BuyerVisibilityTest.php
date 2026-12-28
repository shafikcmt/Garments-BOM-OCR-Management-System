<?php

use App\Models\Buyer;
use App\Models\User;
use App\Support\BuyerScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * One rule for the whole system: a user limited to some buyers never sees another
 * buyer's data. Another buyer's records are written to every table that names a buyer,
 * then every list page a department can open is read and searched for them. A new
 * screen that forgets the buyer scope fails here without anyone adding a test for it.
 *
 * Production Reports are left out on purpose: Production works across all buyers
 * (BuyerScope::NEVER_SCOPED_ROLES).
 */
const BV_SECRET = 'ZZHIDDEN';

/** Insert a row, filling every required column the caller did not name. */
function bvInsert(string $table, array $values): int
{
    foreach (Schema::getColumns($table) as $column) {
        $name = $column['name'];
        if (array_key_exists($name, $values) || $name === 'id' || $column['default'] !== null) {
            continue;
        }
        if (in_array($name, ['created_at', 'updated_at'], true)) {
            $values[$name] = now();
        } elseif (! $column['nullable']) {
            $values[$name] = match (true) {
                str_contains($column['type_name'], 'int'), in_array($column['type_name'], ['numeric', 'float', 'decimal'], true) => 1,
                str_contains($column['type_name'], 'date') => now(),
                default => BV_SECRET.' '.$name,
            };
        }
    }
    $columns = Schema::getColumnListing($table);

    return (int) DB::table($table)->insertGetId(array_intersect_key($values, array_flip($columns)));
}

/** Another buyer's order, from style to payment, in every table that names a buyer. */
function bvSeedHiddenBuyer(): array
{
    $s = BV_SECRET;
    $buyer = Buyer::create(['buyer_code' => 'ZZ', 'buyer_name' => $s.' BUYER', 'is_active' => true]);
    $staff = User::factory()->create()->id;
    $name = ['buyer_name' => $buyer->buyer_name, 'buyer_id' => $buyer->id];

    $season = bvInsert('buyer_seasons', $name + ['name' => $s.' SEASON']);
    $mother = bvInsert('mother_styles', $name + ['buyer_season_id' => $season, 'style_no' => $s.' MOTHER', 'mother_code' => $s.' MOTHER']);
    bvInsert('child_styles', ['mother_style_id' => $mother]);
    $style = ['mother_style_id' => $mother, 'buyer_season_id' => $season];

    $file = bvInsert('excel_files', $name + ['file_name' => $s.'.xlsx', 'original_file_name' => $s.'.xlsx', 'uploaded_by' => $staff, 'total_rows' => 1, 'buyer_season_id' => $season]);
    $row = bvInsert('excel_rows', ['excel_file_id' => $file, 'row_number' => 1]);
    $owner = Role::findOrCreate('merchant', 'web')->id;
    foreach (['buyer_name', 'season_name', 'vendor_name', 'style_name', 'material_description', 'color', 'materials_ordered', 'po_no'] as $i => $key) {
        $header = DB::table('excel_headers')->where('header_key', $key)->value('id')
            ?? bvInsert('excel_headers', ['header_key' => $key, 'header_name' => $key, 'owner_role_id' => $owner, 'position' => $i + 1, 'is_active' => true]);
        DB::table('excel_cells')->insert(['row_id' => $row, 'header_id' => $header, 'value' => match ($key) { 'materials_ordered' => '10', 'po_no' => null, default => $s.' '.$key }]);
    }

    $order = $name + ['excel_file_id' => $file, 'excel_row_id' => $row, 'style_name' => $s.' STYLE', 'vendor_name' => $s.' VENDOR', 'season_name' => $s.' SEASON'];
    $po = bvInsert('booking_pos', $order + ['po_no' => $s.'-PO', 'status' => 'applied', 'generated_at' => now(), 'generated_by' => $staff]);
    $pra = bvInsert('payment_requests', $name + ['request_no' => $s.'-PRA', 'created_by' => $staff, 'status' => 'pending']);
    $order += ['booking_po_id' => $po, 'po_no' => $s.'-PO', 'payment_request_id' => $pra, 'created_by' => $staff];
    bvInsert('payment_request_items', $order);
    bvInsert('email_logs', ['booking_po_id' => $po, 'subject' => $s, 'sent_by' => $staff]);

    foreach (['material_receivings', 'material_bulk_issues', 'material_requisitions', 'material_stock_ledgers'] as $table) {
        bvInsert($table, $order);
    }
    foreach (['booking_delivery_destinations', 'booking_instructions', 'pra_extra_columns', 'style_budgets', 'sales_contracts',
        'consumption_masters', 'costing_templates', 'inquiries', 'meetings', 'follow_up_tasks', 'samples', 'order_lines',
        'export_po_files', 'export_pos', 'inbound_shipments', 'buyer_import_profiles', 'tna_templates'] as $table) {
        bvInsert($table, $name + $style + ['excel_file_id' => $file, 'created_by' => $staff, 'is_active' => true,
            'header_id' => DB::table('excel_headers')->value('id'), 'kind' => 'bill_to', 'title' => $s.' TITLE', 'style_name' => $s.' STYLE']);
    }

    return ['buyer' => $buyer, 'file' => $file, 'row' => $row, 'po' => $po, 'pra' => $pra];
}

/** A user of the department who holds every permission, limited to one other buyer or to none. */
function bvUser(string $role, ?Buyer $only): User
{
    Role::findOrCreate($role, 'web');
    $user = User::factory()->create(['buyer_scope_mode' => $only ? BuyerScope::MODE_SPECIFIC : BuyerScope::MODE_ALL])->assignRole($role);
    $user->givePermissionTo(Permission::where('guard_name', 'web')->get());
    $user->buyers()->sync($only ? [$only->id] : []);

    return $user->fresh();
}

/** Every page that opens without naming a record. */
function bvPages(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true) && $route->getName() && $route->parameterNames() === [])
        ->filter(fn ($route) => in_array('auth', $route->gatherMiddleware(), true))
        ->map(fn ($route) => $route->uri())
        ->reject(fn ($uri) => str_starts_with($uri, 'production-reports'))
        ->unique()->values()->all();
}

function bvLeaks(User $user): array
{
    $leaks = [];
    test()->withoutVite()->actingAs($user);

    foreach (bvPages() as $uri) {
        $response = test()->get('/'.$uri);
        $type = (string) $response->headers->get('content-type');
        // A page that breaks shows nothing, which must not pass for hiding the data.
        if ($response->getStatusCode() >= 500) {
            $leaks[] = $uri.' (error '.$response->getStatusCode().')';
        }
        if ($response->getStatusCode() === 200 && (str_contains($type, 'html') || str_contains($type, 'json'))
            && str_contains((string) $response->getContent(), BV_SECRET)) {
            $leaks[] = $uri;
        }
    }

    return $leaks;
}

it('shows no other buyer data on any page to a user limited to their own buyers', function (string $role) {
    $own = Buyer::create(['buyer_code' => 'AT', 'buyer_name' => 'Ann Taylor', 'is_active' => true]);
    bvSeedHiddenBuyer();

    expect(bvLeaks(bvUser($role, $own)))->toBe([]);

    // The same pages do show it to a user with access to all buyers, so the check above can fail.
    expect(count(bvLeaks(bvUser($role, null))))->toBeGreaterThan(2);
})->with(['merchant', 'supply_chain', 'commercial', 'account', 'store_material_stock']);

it('refuses changes to another buyer settings, and to settings for all buyers', function () {
    $own = Buyer::create(['buyer_code' => 'AT', 'buyer_name' => 'Ann Taylor', 'is_active' => true]);
    $other = bvSeedHiddenBuyer()['buyer'];
    $header = DB::table('excel_headers')->value('id');

    // PRA extra columns.
    $this->actingAs(bvUser('supply_chain', $own));
    $column = \App\Models\PraExtraColumn::where('buyer_id', $other->id)->firstOrFail();
    $form = ['label' => 'Changed', 'header_id' => $header];
    $this->put(route('admin.pra-extra-columns.update', $column), $form + ['buyer_id' => $own->id])->assertForbidden();
    $this->delete(route('admin.pra-extra-columns.destroy', $column))->assertForbidden();
    $this->post(route('admin.pra-extra-columns.store'), $form + ['buyer_id' => $other->id])->assertForbidden();
    $this->post(route('admin.pra-extra-columns.store'), $form)->assertSessionHasErrors('buyer_id');
    $this->post(route('admin.pra-extra-columns.store'), $form + ['buyer_id' => $own->id])->assertSessionHasNoErrors();
    expect(\App\Models\PraExtraColumn::where('label', 'Changed')->pluck('buyer_id')->all())->toBe([$own->id]);

    // PO instructions.
    $shared = \App\Models\BookingInstruction::create(['instruction' => 'Shared', 'is_default' => false, 'is_active' => true]);
    $hidden = \App\Models\BookingInstruction::where('buyer_id', $other->id)->firstOrFail();
    $form = ['instruction' => 'Changed', 'instruction_type' => 'suggestion'];
    foreach ([$shared, $hidden] as $row) {
        $this->get(route('admin.booking-instructions.edit', $row))->assertForbidden();
        $this->put(route('admin.booking-instructions.update', $row), $form + ['buyer_id' => $own->id])->assertForbidden();
        $this->delete(route('admin.booking-instructions.destroy', $row))->assertForbidden();
    }
    $this->post(route('admin.booking-instructions.store'), $form + ['buyer_id' => $own->id])->assertSessionHasNoErrors();

    // Style budgets keep the buyer's name only.
    $budget = \App\Models\StyleBudget::where('buyer_name', $other->buyer_name)->firstOrFail();
    $form = ['style_name' => 'S1', 'season_name' => '', 'budget_amount' => 5];
    $this->patch(route('style-budgets.update', $budget), $form)->assertForbidden();
    $this->delete(route('style-budgets.destroy', $budget))->assertForbidden();
    $this->post(route('style-budgets.store'), $form + ['buyer_name' => $other->buyer_name])->assertForbidden();
    $this->post(route('style-budgets.store'), $form + ['buyer_name' => 'Ann-Taylor'])->assertSessionHasNoErrors();
    $this->withoutVite()->get(route('style-budgets.index'))->assertSee('Ann-Taylor');

    // Sales contracts, one by one and pasted.
    $this->actingAs(bvUser('account', $own));
    $contract = \App\Models\SalesContract::where('buyer_name', $other->buyer_name)->firstOrFail();
    $contract->save(); // sets the matching key the plain insert skipped
    $form = ['sc_no' => $contract->sc_no, 'amount' => 5, 'btb_percent' => 55, 'status' => 'running'];
    $this->post(route('account.contracts.save'), $form + ['buyer_name' => 'Ann Taylor'])->assertForbidden();
    $this->delete(route('account.contracts.destroy', $contract))->assertForbidden();
    $this->post(route('account.contracts.import'), ['pasted' => "{$contract->sc_no}\t\t\t900\t\tAnn Taylor\nSC-NEW-1\t\t\t100\t\tAnn Taylor"])->assertRedirect();
    expect((float) $contract->fresh()->amount)->not->toBe(900.0)
        ->and(\App\Models\SalesContract::where('sc_no', 'SC-NEW-1')->exists())->toBeTrue();
});
