<?php

namespace App\Support;

use InvalidArgumentException;

class RiskMatrix
{
    public const IMPACT_LABELS = [
        1 => 'Tidak Signifikan',
        2 => 'Minor',
        3 => 'Moderat',
        4 => 'Signifikan',
        5 => 'Sangat Signifikan',
    ];

    public const LIKELIHOOD_LABELS = [
        1 => 'Hampir tidak terjadi',
        2 => 'Jarang terjadi',
        3 => 'Kadang terjadi',
        4 => 'Sering terjadi',
        5 => 'Hampir pasti terjadi',
    ];

    public const CAUSE_SOURCES = [
        'Internal',
        'Eksternal',
    ];

    /**
     * Matriks Analisis Risiko 5x5 Non-Linear (Tabel 9).
     * Baris = Tingkat Kemungkinan (1-5), Kolom = Tingkat Dampak (1-5).
     */
    public const MATRIX = [
        5 => [1 => 11, 2 => 15, 3 => 18, 4 => 23, 5 => 25],
        4 => [1 => 6,  2 => 12, 3 => 16, 4 => 19, 5 => 24],
        3 => [1 => 4,  2 => 8,  3 => 14, 4 => 17, 5 => 22],
        2 => [1 => 2,  2 => 7,  3 => 10, 4 => 13, 5 => 21],
        1 => [1 => 1,  2 => 3,  3 => 5,  4 => 9,  5 => 20],
    ];

    public const LEVEL_ORDER = [
        'Sangat Tinggi',
        'Tinggi',
        'Sedang',
        'Rendah',
        'Sangat Rendah',
    ];

    public static function score(int $impactScale, int $likelihoodScale): int
    {
        if (!isset(self::MATRIX[$likelihoodScale][$impactScale])) {
            throw new InvalidArgumentException(
                "Skala dampak ({$impactScale}) dan kemungkinan ({$likelihoodScale}) harus berada pada rentang 1 sampai 5."
            );
        }

        return self::MATRIX[$likelihoodScale][$impactScale];
    }

    public static function levelForScore(int $score): string
    {
        return match (true) {
            $score >= 20 => 'Sangat Tinggi',
            $score >= 16 => 'Tinggi',
            $score >= 11 => 'Sedang',
            $score >= 6 => 'Rendah',
            default => 'Sangat Rendah',
        };
    }

    public static function evaluate(int $impactScale, int $likelihoodScale): array
    {
        $score = self::score($impactScale, $likelihoodScale);
        $level = self::levelForScore($score);

        return [
            'impact_scale' => $impactScale,
            'likelihood_scale' => $likelihoodScale,
            'score' => $score,
            'level' => $level,
            'badge_class' => self::badgeClass($level),
            'cell_class' => self::cellClass($score),
            'hex' => self::hexForScore($score),
        ];
    }

    public static function badgeClass(?string $level): string
    {
        return match ($level) {
            'Sangat Tinggi' => 'bg-red-600 text-white border-red-700',
            'Tinggi' => 'bg-amber-500 text-slate-950 border-amber-600',
            'Sedang' => 'bg-yellow-300 text-slate-900 border-yellow-400',
            'Rendah' => 'bg-lime-400 text-slate-900 border-lime-500',
            'Sangat Rendah' => 'bg-emerald-700 text-white border-emerald-800',
            default => 'bg-slate-100 text-slate-600 border-slate-200',
        };
    }

    public static function cellClass(int $score): string
    {
        return match (self::levelForScore($score)) {
            'Sangat Tinggi' => 'bg-red-600 text-white hover:bg-red-700',
            'Tinggi' => 'bg-amber-400 text-slate-950 hover:bg-amber-500',
            'Sedang' => 'bg-yellow-300 text-slate-900 hover:bg-yellow-400',
            'Rendah' => 'bg-lime-400 text-slate-900 hover:bg-lime-500',
            default => 'bg-emerald-700 text-white hover:bg-emerald-800',
        };
    }

    public static function hexForScore(int $score): string
    {
        return match (self::levelForScore($score)) {
            'Sangat Tinggi' => '#FF0000',
            'Tinggi' => '#FFC000',
            'Sedang' => '#FFFF00',
            'Rendah' => '#92D050',
            default => '#009944',
        };
    }

    /**
     * Grid 5x5 terurut dari Kemungkinan 5 (atas) ke 1 (bawah) dan Dampak 1 (kiri) ke 5 (kanan).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function gridRows(): array
    {
        $rows = [];
        for ($likelihood = 5; $likelihood >= 1; $likelihood--) {
            $cells = [];
            for ($impact = 1; $impact <= 5; $impact++) {
                $cells[] = self::evaluate($impact, $likelihood);
            }
            $rows[] = [
                'likelihood_scale' => $likelihood,
                'likelihood_label' => self::LIKELIHOOD_LABELS[$likelihood],
                'cells' => $cells,
            ];
        }

        return $rows;
    }

    public static function forFrontend(): array
    {
        $lookup = [];
        foreach (self::MATRIX as $likelihood => $impacts) {
            foreach ($impacts as $impact => $score) {
                $lookup["{$impact}-{$likelihood}"] = self::evaluate($impact, $likelihood);
            }
        }

        return [
            'impactLabels' => self::IMPACT_LABELS,
            'likelihoodLabels' => self::LIKELIHOOD_LABELS,
            'lookup' => $lookup,
        ];
    }
}
