<?php

namespace Tests\Unit\Support;

use App\Support\RiskMatrix;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RiskMatrixTest extends TestCase
{
    public function test_all_25_cells_match_tabel_9_matriks_analisis_risiko(): void
    {
        $expected = [
            // likelihood => [impact => [score, level]]
            5 => [
                1 => [11, 'Sedang'],
                2 => [15, 'Sedang'],
                3 => [18, 'Tinggi'],
                4 => [23, 'Sangat Tinggi'],
                5 => [25, 'Sangat Tinggi'],
            ],
            4 => [
                1 => [6,  'Rendah'],
                2 => [12, 'Sedang'],
                3 => [16, 'Tinggi'],
                4 => [19, 'Tinggi'],
                5 => [24, 'Sangat Tinggi'],
            ],
            3 => [
                1 => [4,  'Sangat Rendah'],
                2 => [8,  'Rendah'],
                3 => [14, 'Sedang'],
                4 => [17, 'Tinggi'],
                5 => [22, 'Sangat Tinggi'],
            ],
            2 => [
                1 => [2,  'Sangat Rendah'],
                2 => [7,  'Rendah'],
                3 => [10, 'Rendah'],
                4 => [13, 'Sedang'],
                5 => [21, 'Sangat Tinggi'],
            ],
            1 => [
                1 => [1,  'Sangat Rendah'],
                2 => [3,  'Sangat Rendah'],
                3 => [5,  'Sangat Rendah'],
                4 => [9,  'Rendah'],
                5 => [20, 'Sangat Tinggi'],
            ],
        ];

        $seenScores = [];
        foreach ($expected as $likelihood => $cols) {
            foreach ($cols as $impact => [$expectedScore, $expectedLevel]) {
                $eval = RiskMatrix::evaluate($impact, $likelihood);

                $this->assertSame($expectedScore, $eval['score'], "Mismatch at impact={$impact}, likelihood={$likelihood}");
                $this->assertSame($expectedLevel, $eval['level'], "Mismatch level at impact={$impact}, likelihood={$likelihood}");
                $seenScores[] = $eval['score'];
            }
        }

        sort($seenScores);
        $this->assertSame(range(1, 25), $seenScores);
    }

    public function test_grid_rows_orders_likelihood_5_to_1_and_impact_1_to_5(): void
    {
        $rows = RiskMatrix::gridRows();

        $this->assertCount(5, $rows);
        $this->assertSame(5, $rows[0]['likelihood_scale']);
        $this->assertSame(1, $rows[4]['likelihood_scale']);
        $this->assertSame(11, $rows[0]['cells'][0]['score']); // L=5, I=1
        $this->assertSame(25, $rows[0]['cells'][4]['score']); // L=5, I=5
        $this->assertSame(1, $rows[4]['cells'][0]['score']);  // L=1, I=1
        $this->assertSame(20, $rows[4]['cells'][4]['score']); // L=1, I=5
    }

    public function test_out_of_range_scale_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RiskMatrix::score(6, 3);
    }
}
