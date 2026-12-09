<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * Production Item Master — Phase 1.
 *
 * The master list of materials bought for buyer orders (fabric, sewing trim,
 * packing trim, interlining & filling). It is separate from the General Store's
 * stock_items / item_categories, which are not touched. Nothing here links to
 * BOM, Consumption Master or the Store ledgers yet; that is a later phase.
 *
 * Every table is new, so nothing existing changes. Detail fields differ by
 * category (Thread has Tex and Ply, Zipper has Length), so a category carries
 * its own list of fields (spec_fields) and an item keeps its values in `specs`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_item_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 5)->unique();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('material_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_type_id')->constrained('material_item_types')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('short_code', 6)->unique();
            $table->string('default_uom', 20)->nullable();
            $table->string('examples', 255)->nullable();
            $table->json('spec_fields')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['item_type_id', 'is_active']);
        });

        // Suggestions for a detail field (Material, Color...). Learned from saved items.
        Schema::create('material_options', function (Blueprint $table) {
            $table->id();
            $table->string('field_key', 60);
            $table->foreignId('category_id')->nullable()->constrained('material_categories')->cascadeOnDelete();
            $table->string('value', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['field_key', 'category_id']);
        });

        Schema::create('material_items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 30)->unique();
            $table->foreignId('item_type_id')->constrained('material_item_types');
            $table->foreignId('category_id')->constrained('material_categories');
            $table->string('name', 255);
            $table->boolean('name_is_custom')->default(false);
            $table->string('supplier_article_no', 80)->nullable();
            $table->string('sap_code', 60)->nullable();
            $table->json('specs')->nullable();
            $table->string('spec_signature', 40)->nullable()->index();
            $table->string('stock_uom', 20)->nullable();
            $table->string('purchase_uom', 20)->nullable();
            $table->decimal('uom_conversion', 18, 6)->nullable();
            $table->decimal('default_wastage', 8, 3)->nullable();
            $table->decimal('safety_level', 18, 3)->nullable();
            $table->decimal('standard_price', 18, 4)->nullable();
            $table->string('status', 12)->default('active');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['category_id', 'status']);
            $table->index('name');
        });

        $this->seed();
        $this->seedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('material_items');
        Schema::dropIfExists('material_options');
        Schema::dropIfExists('material_categories');
        Schema::dropIfExists('material_item_types');

        foreach (['production_items.view', 'production_items.create', 'production_items.edit', 'production_items.setup'] as $name) {
            Permission::where('name', $name)->first()?->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seed(): void
    {
        $now = now();
        $types = [
            ['FAB', 'Fabric', 'Fabric for the garment body, lining and pocketing'],
            ['TRM', 'Sewing Trim', 'Everything sewn or fixed on the garment'],
            ['PKG', 'Packing Trim', 'Everything used to pack the finished garment'],
            ['INS', 'Interlining & Filling', 'Interlining, padding, quilting, down, foam'],
        ];
        $typeIds = [];
        foreach ($types as $i => [$code, $name, $desc]) {
            $typeIds[$code] = DB::table('material_item_types')->insertGetId([
                'code' => $code, 'name' => $name, 'description' => $desc, 'sort_order' => $i + 1,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // type, name, short code, default unit, examples, detail fields
        $cats = [
            ['FAB', 'Woven', 'WVN', 'Meter', 'Poplin, twill, denim, canvas, oxford', 'Fabric name, Composition, Construction, Width, GSM, Finish, Dye type, Color'],
            ['FAB', 'Knit', 'KNT', 'Kg', 'Jersey, rib, fleece, interlock', 'Fabric name, Composition, Width, GSM, Finish, Dye type, Color'],
            ['FAB', 'Non-Woven', 'NWV', 'Meter', 'Non-woven fabric', 'Composition, Width, GSM, Color'],
            ['FAB', 'Leather & PU', 'LTH', 'Meter', 'Leather, synthetic leather', 'Material, Thickness, Finish, Color'],
            ['FAB', 'Fur & Felt', 'FUR', 'Meter', 'Faux fur, felt', 'Material, Thickness, Width, Color'],
            ['TRM', 'Thread', 'THD', 'Cone', 'Sewing thread, overlock thread', 'Material, Type, Tex, Ply, Length per cone, Color'],
            ['TRM', 'Zipper', 'ZIP', 'Piece', 'Zipper, zipper puller', 'Type, Size, Length, Tape color, Puller, Brand'],
            ['TRM', 'Button & Snap', 'BTN', 'Piece', 'Snap button, shank button, 4-hole button', 'Type, Material, Size, Finish, Color'],
            ['TRM', 'Eyelet & Rivet', 'EYL', 'Piece', 'Eyelet, rivet', 'Material, Size, Finish'],
            ['TRM', 'Elastic', 'ELS', 'Meter', 'Elastic band', 'Material, Width, Type, Color'],
            ['TRM', 'Tape & Webbing', 'TPE', 'Meter', 'Woven tape, velcro, piping, reflective tape, seam sealing tape', 'Type, Material, Width, Color'],
            ['TRM', 'Cord & Stopper', 'CRD', 'Meter', 'Drawcord, cord stopper', 'Type, Material, Size, Color'],
            ['TRM', 'Buckle & Hardware', 'BKL', 'Piece', 'Buckle, hook, fastener, metal plate', 'Type, Material, Size, Finish'],
            ['TRM', 'Label & Badge', 'LBL', 'Piece', 'Main label, care label, size label, badge, patch', 'Label type, Material, Size, Buyer, Color'],
            ['TRM', 'Shoulder Pad', 'SPD', 'Piece', 'Shoulder pad', 'Type, Size, Thickness'],
            ['TRM', 'Belt', 'BLT', 'Piece', 'Belt', 'Material, Width, Length, Color'],
            ['TRM', 'Other Trim', 'OTR', 'Piece', 'Any trim not in the list above', 'Type, Material, Size, Color'],
            ['PKG', 'Hanger', 'HNG', 'Piece', 'Plastic or wooden hanger', 'Type, Material, Size, Logo or plain, Color'],
            ['PKG', 'Polybag', 'PLY', 'Piece', 'Polybag, resealable bag', 'Material, Size, Print, Color'],
            ['PKG', 'Carton', 'CTN', 'Piece', 'Export carton, inner box', 'Ply, Size, Print'],
            ['PKG', 'Tag & Sticker', 'TAG', 'Piece', 'Hang tag, price tag, barcode sticker, size sticker', 'Type, Material, Size, Buyer, Print'],
            ['PKG', 'Paper & Cardboard', 'PPR', 'Piece', 'Paper bag, tissue paper, cardboard, insert', 'Type, Paper kind, Size, GSM'],
            ['PKG', 'Packing Tape', 'PTP', 'Roll', 'Adhesive tape, wrapping tape, strapping tape', 'Type, Width, Length, Color'],
            ['PKG', 'Packing Accessory', 'PAC', 'Piece', 'Butterfly, clip, pin, sizer, collar band, collar stay, belly band', 'Type, Material, Size'],
            ['PKG', 'Protective Item', 'PRT', 'Piece', 'Dry sachet, anti-mold, foam', 'Type, Size, Weight'],
            ['PKG', 'Extra Material Bag', 'EMB', 'Piece', 'Spare button or thread bag', 'Size, Material'],
            ['PKG', 'Other Packing', 'OPK', 'Piece', 'Any packing item not in the list above', 'Type, Material, Size'],
            ['INS', 'Interlining', 'ITL', 'Meter', 'Fusible, non-fusible interlining', 'Type, Fusible, Composition, Width, Weight, Color'],
            ['INS', 'Padding & Wadding', 'PAD', 'Meter', 'Wadding, padding', 'Material, Weight, Width, Color'],
            ['INS', 'Quilting', 'QLT', 'Meter', 'Quilted fabric', 'Face fabric, Quilt pattern, Filling, Width, Color'],
            ['INS', 'Down & Feather', 'DWN', 'Kg', 'Duck or goose down, feather', 'Type, Fill power, Down percent'],
            ['INS', 'Foam', 'FOM', 'Meter', 'Foam sheet', 'Thickness, Density, Width'],
        ];
        $order = 0;
        foreach ($cats as [$type, $name, $short, $uom, $examples, $fields]) {
            $spec = collect(explode(',', $fields))->map(fn ($l) => trim($l))->filter()
                ->map(fn ($l) => ['key' => Str::slug($l, '_'), 'label' => $l])->values()->all();
            DB::table('material_categories')->insert([
                'item_type_id' => $typeIds[$type], 'name' => $name, 'short_code' => $short, 'default_uom' => $uom,
                'examples' => $examples, 'spec_fields' => json_encode($spec), 'sort_order' => ++$order,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $options = [
            'color' => ['White', 'Off White', 'Black', 'Navy', 'Grey', 'Red', 'Blue', 'Green', 'Yellow', 'Orange', 'Brown', 'Pink', 'Beige', 'Khaki', 'Cream', 'Maroon'],
            'material' => ['Polyester', 'Cotton', 'Polyester & Cotton', 'Nylon', 'Viscose', 'Wool', 'Metal', 'Plastic', 'Rubber', 'Leather', 'Brass', 'Alloy', 'Paper', 'PE', 'PP', 'PVC'],
        ];
        foreach ($options as $key => $values) {
            foreach ($values as $v) {
                DB::table('material_options')->insert(['field_key' => $key, 'category_id' => null, 'value' => $v, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    private function seedPermissions(): void
    {
        DB::transaction(function () {
            $grants = [
                'production_items.view' => ['store', 'store_material_stock', 'management', 'merchant', 'admin'],
                'production_items.create' => ['store', 'admin'],
                'production_items.edit' => ['store', 'admin'],
                'production_items.setup' => ['store', 'admin'],
            ];
            foreach ($grants as $name => $roles) {
                $permission = Permission::findOrCreate($name, 'web');
                foreach ($roles as $role) {
                    Role::where('name', $role)->first()?->givePermissionTo($permission);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
};
