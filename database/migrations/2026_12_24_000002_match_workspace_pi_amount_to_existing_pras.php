<?php

use App\Http\Controllers\Shared\ExcelFileController;
use App\Models\ExcelFile;
use App\Models\PaymentRequestItem;
use App\Support\PraPpBilling;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PRAs created before the Billed / Free choice was saved to the Workspace left
 * its PI Amount on the old figure. Set PP Qty Free on the rows of every live PRA
 * to what that PRA billed and recalculate those files.
 *
 * Data only, no PRA is changed. A file that fails is logged and skipped so it can
 * never hold up a deploy. down() does nothing: the change is in the file history.
 */
return new class extends Migration
{
    public function up(): void
    {
        $fileIds = PaymentRequestItem::query()->whereNotNull('excel_file_id')->distinct()->pluck('excel_file_id');

        foreach ($fileIds as $fileId) {
            try {
                DB::transaction(function () use ($fileId) {
                    $billed = PraPpBilling::forFile((int) $fileId);
                    $file = ExcelFile::find($fileId);

                    if ($billed === [] || ! $file) {
                        return;
                    }

                    $userId = (int) $file->uploaded_by;
                    $sheet = app(ExcelFileController::class);
                    $sheet->savePpQtyFree(array_map(fn (float $pp) => $pp <= 0, $billed), $userId);
                    $sheet->recalculateFile($file, $userId);
                });
            } catch (\Throwable $e) {
                Log::warning('PI Amount could not be matched to its PRA for file ' . $fileId . ': ' . $e->getMessage());
            }
        }
    }

    public function down(): void
    {
        //
    }
};
