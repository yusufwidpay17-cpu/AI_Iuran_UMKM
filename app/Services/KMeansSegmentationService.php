<?php

namespace App\Services;

use App\Models\FiturPolaBayar;
use App\Models\MlModel;
use App\Models\SegmentasiPedagang;
use Illuminate\Support\Facades\DB;

class KMeansSegmentationService
{
    private const FEATURE_COLS = [
        'total_hari_tagihan',
        'jumlah_lunas',
        'jumlah_terlambat',
        'jumlah_bayar_sebagian',
        'rata_rata_keterlambatan_hari',
        'rasio_ketepatan_bayar',
        'total_nominal_tagihan',
        'total_nominal_dibayar',
        'total_tunggakan',
    ];

    /**
     * Train K-Means clustering directly in PHP from the latest fitur_pola_bayar batch.
     * Used as a serverless-compatible engine when Python/scikit-learn is unavailable.
     */
    public function runFromLatestFeatures(): array
    {
        $latestTimestamp = FiturPolaBayar::max('dihitung_pada');
        if (!$latestTimestamp) {
            return [
                'success' => false,
                'message' => 'Belum ada data fitur_pola_bayar untuk dianalisis.',
            ];
        }

        $records = FiturPolaBayar::where('dihitung_pada', $latestTimestamp)->get();
        $nSamples = $records->count();
        if ($nSamples === 0) {
            return [
                'success' => false,
                'message' => 'Data fitur pola bayar kosong.',
            ];
        }

        // Build raw matrix (nSamples x 9)
        $rawMatrix = [];
        foreach ($records as $rec) {
            $row = [];
            foreach (self::FEATURE_COLS as $col) {
                $row[] = (float) $rec->{$col};
            }
            $rawMatrix[] = $row;
        }

        $scaledMatrix = $this->standardize($rawMatrix);
        $pcaCoords = $this->compute2dPca($scaledMatrix);

        $nClusters = min(3, $nSamples);
        if ($nClusters < 2) {
            $labels = array_fill(0, $nSamples, 0);
            $score = 0.0;
        } else {
            $labels = $this->fitKMeans($scaledMatrix, $nClusters, 100);
            $score = $this->computeSilhouetteScore($scaledMatrix, $labels);
        }

        // Group mean rasio_ketepatan_bayar per cluster to assign consistent semantic labels
        $clusterRatios = [];
        foreach ($records as $idx => $rec) {
            $cid = $labels[$idx];
            $clusterRatios[$cid][] = (float) $rec->rasio_ketepatan_bayar;
        }

        $clusterMeans = [];
        foreach ($clusterRatios as $cid => $ratios) {
            $clusterMeans[$cid] = array_sum($ratios) / count($ratios);
        }
        asort($clusterMeans);
        $sortedIds = array_keys($clusterMeans);

        $labelMapping = [];
        if (count($sortedIds) === 3) {
            $labelMapping[$sortedIds[0]] = 'Berisiko';
            $labelMapping[$sortedIds[1]] = 'Cukup Rajin';
            $labelMapping[$sortedIds[2]] = 'Pembayar Rajin';
        } elseif (count($sortedIds) === 2) {
            $labelMapping[$sortedIds[0]] = 'Berisiko';
            $labelMapping[$sortedIds[1]] = 'Pembayar Rajin';
        } else {
            $labelMapping[$sortedIds[0]] = 'Pembayar Rajin';
        }

        $periodeAwal = $records->min('periode_awal');
        $periodeAkhir = $records->max('periode_akhir');

        DB::transaction(function () use ($records, $rawMatrix, $pcaCoords, $labels, $labelMapping, $nClusters, $score, $periodeAwal, $periodeAkhir) {
            MlModel::query()->update(['is_active' => false]);

            $model = MlModel::create([
                'nama_model' => 'K-Means Segmentasi Pedagang ' . now()->format('d/m/Y H:i'),
                'algoritma' => 'K-Means',
                'jumlah_cluster' => $nClusters,
                'parameter' => [
                    'init' => 'k-means++',
                    'random_state' => 42,
                    'n_init' => 10,
                    'engine' => 'php-serverless',
                ],
                'silhouette_score' => round($score, 4),
                'path_model_pkl' => null,
                'path_scaler_pkl' => null,
                'periode_data_awal' => $periodeAwal,
                'periode_data_akhir' => $periodeAkhir,
                'is_active' => true,
                'trained_at' => now(),
            ]);

            foreach ($records as $idx => $rec) {
                $snapshot = [];
                foreach (self::FEATURE_COLS as $cIdx => $col) {
                    $snapshot[$col] = $rawMatrix[$idx][$cIdx];
                }
                $snapshot['pc1'] = round($pcaCoords[$idx][0], 6);
                $snapshot['pc2'] = round($pcaCoords[$idx][1], 6);

                $clusterIndex = (int) $labels[$idx];
                $labelSegmen = $labelMapping[$clusterIndex] ?? 'Pembayar Rajin';

                SegmentasiPedagang::updateOrCreate(
                    ['pedagang_id' => $rec->pedagang_id],
                    [
                        'ml_model_id' => $model->id,
                        'cluster_index' => $clusterIndex,
                        'label_segmen' => $labelSegmen,
                        'fitur_snapshot' => $snapshot,
                        'tanggal_analisis' => now(),
                    ]
                );
            }
        });

        return [
            'success' => true,
            'samples' => $nSamples,
            'clusters' => $nClusters,
            'silhouette_score' => round($score, 4),
        ];
    }

    private function standardize(array $matrix): array
    {
        $n = count($matrix);
        $d = count($matrix[0]);
        $means = array_fill(0, $d, 0.0);
        $stds = array_fill(0, $d, 0.0);

        for ($j = 0; $j < $d; $j++) {
            $sum = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $sum += $matrix[$i][$j];
            }
            $means[$j] = $sum / $n;

            $sq = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $diff = $matrix[$i][$j] - $means[$j];
                $sq += $diff * $diff;
            }
            $std = sqrt($sq / $n);
            $stds[$j] = $std > 1e-12 ? $std : 1.0;
        }

        $scaled = [];
        for ($i = 0; $i < $n; $i++) {
            $row = [];
            for ($j = 0; $j < $d; $j++) {
                $row[] = ($matrix[$i][$j] - $means[$j]) / $stds[$j];
            }
            $scaled[] = $row;
        }

        return $scaled;
    }

    private function fitKMeans(array $data, int $k, int $maxIter = 100): array
    {
        $n = count($data);
        $d = count($data[0]);

        // Deterministic k-means++ initialization (starting from point with smallest norm)
        $centroids = [];
        $norms = [];
        for ($i = 0; $i < $n; $i++) {
            $norms[$i] = $this->sqDist($data[$i], array_fill(0, $d, 0.0));
        }
        asort($norms);
        $firstIdx = array_key_first($norms);
        $centroids[] = $data[$firstIdx];

        for ($c = 1; $c < $k; $c++) {
            $bestIdx = 0;
            $bestDist = -1.0;
            for ($i = 0; $i < $n; $i++) {
                $minDist = INF;
                foreach ($centroids as $cent) {
                    $dist = $this->sqDist($data[$i], $cent);
                    if ($dist < $minDist) {
                        $minDist = $dist;
                    }
                }
                if ($minDist > $bestDist) {
                    $bestDist = $minDist;
                    $bestIdx = $i;
                }
            }
            $centroids[] = $data[$bestIdx];
        }

        $labels = array_fill(0, $n, 0);
        for ($iter = 0; $iter < $maxIter; $iter++) {
            $changed = false;
            $sums = array_fill(0, $k, array_fill(0, $d, 0.0));
            $counts = array_fill(0, $k, 0);

            for ($i = 0; $i < $n; $i++) {
                $bestCluster = 0;
                $bestDist = INF;
                for ($c = 0; $c < $k; $c++) {
                    $dist = $this->sqDist($data[$i], $centroids[$c]);
                    if ($dist < $bestDist) {
                        $bestDist = $dist;
                        $bestCluster = $c;
                    }
                }
                if ($labels[$i] !== $bestCluster) {
                    $labels[$i] = $bestCluster;
                    $changed = true;
                }
                $counts[$bestCluster]++;
                for ($j = 0; $j < $d; $j++) {
                    $sums[$bestCluster][$j] += $data[$i][$j];
                }
            }

            for ($c = 0; $c < $k; $c++) {
                if ($counts[$c] > 0) {
                    for ($j = 0; $j < $d; $j++) {
                        $centroids[$c][$j] = $sums[$c][$j] / $counts[$c];
                    }
                }
            }

            if (!$changed) {
                break;
            }
        }

        return $labels;
    }

    private function compute2dPca(array $data): array
    {
        $n = count($data);
        $d = count($data[0]);
        if ($n <= 1) {
            return array_fill(0, $n, [0.0, 0.0]);
        }

        // Covariance matrix X^T * X / n
        $cov = array_fill(0, $d, array_fill(0, $d, 0.0));
        for ($a = 0; $a < $d; $a++) {
            for ($b = $a; $b < $d; $b++) {
                $sum = 0.0;
                for ($i = 0; $i < $n; $i++) {
                    $sum += $data[$i][$a] * $data[$i][$b];
                }
                $val = $sum / $n;
                $cov[$a][$b] = $val;
                $cov[$b][$a] = $val;
            }
        }

        // Power iteration for top 2 eigenvectors
        $v1 = $this->powerIteration($cov, $d);
        // Deflate matrix
        $lambda1 = $this->rayleigh($cov, $v1, $d);
        $cov2 = $cov;
        for ($a = 0; $a < $d; $a++) {
            for ($b = 0; $b < $d; $b++) {
                $cov2[$a][$b] -= $lambda1 * $v1[$a] * $v1[$b];
            }
        }
        $v2 = $this->powerIteration($cov2, $d);

        $coords = [];
        for ($i = 0; $i < $n; $i++) {
            $pc1 = 0.0;
            $pc2 = 0.0;
            for ($j = 0; $j < $d; $j++) {
                $pc1 += $data[$i][$j] * $v1[$j];
                $pc2 += $data[$i][$j] * $v2[$j];
            }
            $coords[] = [$pc1, $pc2];
        }

        return $coords;
    }

    private function powerIteration(array $mat, int $d, int $iters = 40): array
    {
        $v = [];
        for ($i = 0; $i < $d; $i++) {
            $v[] = 1.0 / sqrt($d);
        }

        for ($it = 0; $it < $iters; $it++) {
            $next = array_fill(0, $d, 0.0);
            for ($a = 0; $a < $d; $a++) {
                for ($b = 0; $b < $d; $b++) {
                    $next[$a] += $mat[$a][$b] * $v[$b];
                }
            }
            $norm = sqrt(array_sum(array_map(fn($x) => $x * $x, $next)));
            if ($norm < 1e-12) {
                return $v;
            }
            for ($a = 0; $a < $d; $a++) {
                $v[$a] = $next[$a] / $norm;
            }
        }

        return $v;
    }

    private function rayleigh(array $mat, array $v, int $d): float
    {
        $sum = 0.0;
        for ($a = 0; $a < $d; $a++) {
            $rowDot = 0.0;
            for ($b = 0; $b < $d; $b++) {
                $rowDot += $mat[$a][$b] * $v[$b];
            }
            $sum += $v[$a] * $rowDot;
        }
        return $sum;
    }

    private function computeSilhouetteScore(array $data, array $labels): float
    {
        $n = count($data);
        $clusters = array_unique($labels);
        if (count($clusters) < 2 || $n <= count($clusters)) {
            return 0.0;
        }

        $scores = [];
        for ($i = 0; $i < $n; $i++) {
            $ownCluster = $labels[$i];
            $sameDists = [];
            $otherDists = [];

            for ($j = 0; $j < $n; $j++) {
                if ($i === $j) {
                    continue;
                }
                $dist = sqrt($this->sqDist($data[$i], $data[$j]));
                if ($labels[$j] === $ownCluster) {
                    $sameDists[] = $dist;
                } else {
                    $otherDists[$labels[$j]][] = $dist;
                }
            }

            if (empty($sameDists) || empty($otherDists)) {
                $scores[] = 0.0;
                continue;
            }

            $a = array_sum($sameDists) / count($sameDists);
            $b = INF;
            foreach ($otherDists as $dists) {
                $mean = array_sum($dists) / count($dists);
                if ($mean < $b) {
                    $b = $mean;
                }
            }

            $denom = max($a, $b);
            $scores[] = $denom > 1e-12 ? ($b - $a) / $denom : 0.0;
        }

        return array_sum($scores) / count($scores);
    }

    private function sqDist(array $a, array $b): float
    {
        $sum = 0.0;
        $d = count($a);
        for ($i = 0; $i < $d; $i++) {
            $diff = $a[$i] - $b[$i];
            $sum += $diff * $diff;
        }
        return $sum;
    }
}
