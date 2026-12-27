<?php

namespace App\Http\Middleware;

use App\Models\ProductionReportUpload;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the hand-entry routes of Production Reports while config
 * production.manual_entry is off, so an old bookmark or an open tab cannot
 * still save rows. The person is sent to Upload Excel for the same report.
 */
class EnsureProductionManualEntry
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        if (config('production.manual_entry')) {
            return $next($request);
        }

        $message = 'Manual entry is switched off. Upload the Excel file instead.';
        abort_unless(ProductionReportUpload::mayUpload($request->user(), $type), 403, $message);

        return redirect()->route('production_reports.upload', ['type' => $type])
            ->with($request->isMethod('GET') ? 'info' : 'error', $message);
    }
}
