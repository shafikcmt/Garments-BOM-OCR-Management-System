<?php

namespace App\Support;

/**
 * Memory and time for drawing one PDF.
 *
 * PHP's default 128 MB is enough for about a hundred lines. A Final Requisition
 * of 279 items needs about 260 MB, and its By Category version about 400 MB, so
 * on the default limits the PDF tab showed an error page instead of the document.
 *
 * Limits are only ever raised: a server that already allows more keeps its own.
 */
class PdfLimits
{
    public const MEMORY = '1024M';

    public const SECONDS = 300;

    public static function raise(): void
    {
        $memory = ini_parse_quantity((string) ini_get('memory_limit'));

        // -1 is "no limit".
        if ($memory > 0 && $memory < ini_parse_quantity(self::MEMORY)) {
            @ini_set('memory_limit', self::MEMORY);
        }

        // 0 is "no limit" (the command line and the queue).
        $seconds = (int) ini_get('max_execution_time');
        if ($seconds > 0) {
            @set_time_limit(max($seconds, self::SECONDS));
        }
    }
}
