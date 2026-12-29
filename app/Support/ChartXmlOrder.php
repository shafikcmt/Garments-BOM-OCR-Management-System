<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

/**
 * PhpSpreadsheet writes two chart settings (the axis text style and a fixed axis start) in a different order
 * than the Excel file format asks for. Most programs do not mind, but a strict one may offer to "repair" the
 * file, so the parts are put in the right order here. The columns are also made wider: PhpSpreadsheet has no
 * setting for the gap between them.
 */
final class ChartXmlOrder
{
    private const NS = 'http://schemas.openxmlformats.org/drawingml/2006/chart';

    /** @param int $gap space between columns, in % of the column width */
    public static function fix(string $xlsx, int $gap = 60): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            file_put_contents($path, $xlsx);
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                return $xlsx;
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match('#^xl/charts/chart\d+\.xml$#', $name)) {
                    $zip->addFromString($name, self::chart((string) $zip->getFromIndex($i), $gap));
                }
            }

            return $zip->close() ? (string) file_get_contents($path) : $xlsx;
        } finally {
            @unlink($path);
        }
    }

    private static function chart(string $xml, int $gap): string
    {
        $doc = new DOMDocument;
        if (! $doc->loadXML($xml)) {
            return $xml;
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('c', self::NS);

        // Axis: shape style first, then text style.
        foreach ($xp->query('//c:catAx | //c:valAx') as $axis) {
            $shape = $xp->query('c:spPr', $axis)->item(0);
            $text = $xp->query('c:txPr', $axis)->item(0);
            if ($shape && $text) {
                $axis->insertBefore($shape, $text);
            }
        }
        // Scale: direction first, then the fixed start or end.
        foreach ($xp->query('//c:scaling') as $scale) {
            $direction = $xp->query('c:orientation', $scale)->item(0);
            $limit = $xp->query('c:max | c:min', $scale)->item(0);
            if ($direction && $limit) {
                $scale->insertBefore($direction, $limit);
            }
        }
        foreach ($xp->query('//c:barChart/c:gapWidth') as $g) {
            /** @var DOMElement $g */
            $g->setAttribute('val', (string) $gap);
        }

        return (string) $doc->saveXML();
    }
}
