<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\AxisText;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\ChartColor;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\GridLines;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

/** The Excel charts of the production report, all in one style. They read the Chart Data sheet. */
final class ProductionReportChart
{
    public const BLUE = '1F5FA8';

    public const GREY = '8A97B1';

    public const ORANGE = 'F59E0B';

    /** On track, Watch, Behind */
    public const STATUS = ['16A34A', 'F59E0B', 'DC2626'];

    /**
     * Columns from the first $data columns, stacked when they are the three statuses (only one of them has a
     * value per day or line), and a line over them from the next column: the plan or the target.
     *
     * @param  array{headings: list<string>, rows: list<list<mixed>>, col: int}  $data
     * @param  list<string>  $colors
     * @param  string  $title  inside the chart; the dashboard writes its titles in cells instead
     */
    public static function plot(array $data, array $colors, ?int $lineAt = null, string $lineColor = '', string $format = '#,##0', bool $bars = false, string $title = ''): Chart
    {
        $n = count($data['rows']);
        $range = function (int $i, int $from, int $to) use ($data) {
            $c = '$'.Coordinate::stringFromColumnIndex($data['col'] + $i).'$';

            return "'Chart Data'!".$c.$from.($to > $from ? ':'.$c.$to : '');
        };
        $series = function (string $type, ?string $grouping, array $idx, array $color) use ($data, $n, $range) {
            $labels = $cats = $values = [];
            foreach (array_values($idx) as $k => $i) {
                $labels[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $range($i + 1, 2, 2), null, 1, [$data['headings'][$i + 1]]);
                $cats[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $range(0, 3, $n + 2), null, $n, array_column($data['rows'], 0));
                $v = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $range($i + 1, 3, $n + 2), null, $n, array_map(fn ($r) => $r[$i + 1], $data['rows']));
                if ($type === DataSeries::TYPE_LINECHART) {
                    $v->setLineColorProperties($color[$k]);
                    $v->setLineStyleProperties(2);
                    $v->setPointMarker('none');
                } else {
                    $v->setFillColor($color[$k]);
                }
                $values[] = $v;
            }

            return new DataSeries($type, $grouping, array_keys($values), $labels, $cats, $values);
        };

        $stacked = count($colors) === 3;
        $columns = $series(DataSeries::TYPE_BARCHART, $stacked ? DataSeries::GROUPING_STACKED : DataSeries::GROUPING_CLUSTERED, array_keys($colors), $colors);
        $columns->setPlotDirection($bars ? DataSeries::DIRECTION_BAR : DataSeries::DIRECTION_COL);
        $groups = [$columns];
        if ($lineAt !== null) {
            $groups[] = $series(DataSeries::TYPE_LINECHART, DataSeries::GROUPING_STANDARD, [$lineAt], [$lineColor]);
        }

        $x = self::axis();
        $y = self::axis();
        $y->setAxisNumberProperties($format);
        $y->setAxisOption('minimum', '0');
        $grid = new GridLines;
        $grid->setLineColorProperties('E9EDF5');
        $y->setMajorGridlines($grid);

        $legend = null;
        if (count($colors) + ($lineAt !== null ? 1 : 0) > 1) {
            $legend = new Legend(Legend::POSITION_TOP, null, false);
            $legend->setLegendText(self::axisText());
        }

        $chart = new Chart('chart'.$data['col'], $title === '' ? null : self::title($title), $legend, new PlotArea(null, $groups), true, DataSeries::EMPTY_AS_GAP, null, null, $x, $y);
        $chart->setAutoTitleDeleted($title === '');
        $chart->getBorderLines()->setLineColorProperties($title === '' ? 'FFFFFF' : 'DFE5F2');

        return $chart;
    }

    private static function title(string $text): Title
    {
        $rich = new RichText;
        $font = $rich->createTextRun($text)->getFont();
        $font->setName('Arial')->setLatin('Arial')->setSize(11)->setBold(true);
        $font->setChartColor(['value' => '0F1B4D', 'type' => ChartColor::EXCEL_COLOR_TYPE_RGB, 'alpha' => null]);

        return new Title($rich);
    }

    private static function axis(): Axis
    {
        $a = new Axis;
        $a->setAxisText(self::axisText());
        $a->setLineColorProperties('CFD9EC');

        return $a;
    }

    private static function axisText(): AxisText
    {
        $t = new AxisText;
        $t->getFont()->setSize(8);
        $t->getFillColorObject()->setColorProperties('5D6A89', null, ChartColor::EXCEL_COLOR_TYPE_RGB);

        return $t;
    }
}
