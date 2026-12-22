<?php

namespace App\Services\PoPdf;

/**
 * One printed PO layout, recognised by the words on the document and never by
 * the buyer's record, so a renamed buyer or a second company using the same
 * form still works. A new layout is a new class listed in PoPdfReader.
 *
 * read() returns only what is printed. Anything uncertain is left null for the
 * person to fill, and stated_qty is the total PRINTED on the PDF, not the sum
 * of the lines, so saving still catches a line that was read wrongly.
 */
abstract class PoLayout
{
    abstract public function matches(string $text): bool;

    /**
     * @param  string  $text  pdftotext -layout output, pages separated by \f
     * @return list<array<string, mixed>>  see draft()
     */
    abstract public function read(string $text): array;

    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines  each with 'sizes' => [size => qty] and 'qty'
     */
    protected function draft(array $header, array $lines): array
    {
        return array_merge([
            'po_no' => null, 'contract_no' => null, 'season' => null, 'po_date' => null,
            'buyer_version' => null, 'currency' => null, 'stated_qty' => null,
        ], $header, ['lines' => array_map(fn ($line) => array_merge([
            'item_no' => null, 'style_no' => null, 'style_name' => null, 'color' => null, 'destination' => null,
            'ship_mode' => null, 'ihod' => null, 'unit_price' => null, 'qty' => 0, 'sizes' => [],
        ], $line), $lines)]);
    }

    protected function find(string $pattern, string $text): ?string
    {
        return preg_match($pattern, $text, $m) ? trim($m[1]) : null;
    }

    /** A date in the layout's own, known format; null when it is not a real date. */
    protected function date(string $format, ?string $value): ?string
    {
        $date = $value === null ? false : \DateTimeImmutable::createFromFormat('!' . $format, ucwords(strtolower($value), '-'));

        return $date && strcasecmp($date->format($format), $value) === 0 ? $date->format('Y-m-d') : null;
    }

    /** "1.666", "1,666" and "1666" are the same number of pieces. */
    protected function pieces(?string $value): ?int
    {
        return $value === null ? null : (int) preg_replace('/\D/', '', $value);
    }

    protected function shipMode(?string $value): ?string
    {
        $value = strtolower((string) $value);

        return match (true) {
            (bool) preg_match('/sea.*air/', $value) => 'sea_air',
            (bool) preg_match('/courier|dhl/', $value) => 'courier',
            (bool) preg_match('/\bair\b/', $value) => 'air',
            (bool) preg_match('/\bsea\b|ocean/', $value) => 'sea',
            default => null,
        };
    }

    protected function country(?string $value): ?string
    {
        return match (strtoupper(trim((string) $value))) {
            '' => null,
            'UNITED STATES', 'UNITED STATES PORTS', 'UNITED STATES OF AMERICA' => 'USA',
            'UNITED KINGDOM' => 'UK',
            default => trim($value),
        };
    }

    /** @return list<array{0: string, 1: int}> every word with the column its last letter stands in */
    protected function words(string $line, string $pattern = '/\S+/u'): array
    {
        preg_match_all($pattern, $line, $m, PREG_OFFSET_CAPTURE);

        return array_map(fn ($w) => [$w[0], mb_strlen(substr($line, 0, $w[1])) + mb_strlen($w[0])], $m[0]);
    }
}
