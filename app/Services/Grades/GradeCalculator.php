<?php

namespace App\Services\Grades;

/**
 * Calcul des moyennes et des rangs d'une classe sur un trimestre.
 * Fonctions pures (sans base de données) pour pouvoir être testées isolément.
 *
 * Règles PROVISOIRES (config/notes.php) :
 * - moyenne de matière = (moyenne des devoirs × p1 + composition × p2) / (p1 + p2),
 *   seulement avec les parties présentes ; un absent n'est pas compté ;
 * - moyenne générale = Σ(moyenne de matière × coefficient) / Σ coefficients des
 *   matières où l'élève a au moins une note ;
 * - rang sur la moyenne générale arrondie au centième, ex aequo au même rang ;
 *   un élève sans aucune note n'est pas classé.
 */
class GradeCalculator
{
    /**
     * @param  list<int>  $studentIds
     * @param  array<int, int>  $coefficients  subject_id => coefficient
     * @param  list<array{id:int, subject_id:int, kind:string, scale:int}>  $evaluations
     * @param  array<int, array<int, float|null>>  $scores  evaluation_id => [student_id => note (null = absent)]
     * @param  int  $scale  barème de la classe (10 ou 20)
     * @param  array{devoir:int|float, composition:int|float}  $weights
     * @return array{students: array<int, array>, class: array}
     */
    public static function compute(array $studentIds, array $coefficients, array $evaluations, array $scores, int $scale, array $weights): array
    {
        $students = [];
        foreach ($studentIds as $sid) {
            $subjects = [];
            $points = 0.0;
            $coefSum = 0;
            foreach ($coefficients as $subjectId => $coef) {
                $parts = ['devoir' => [], 'composition' => []];
                foreach ($evaluations as $e) {
                    if ($e['subject_id'] !== $subjectId) {
                        continue;
                    }
                    $score = $scores[$e['id']][$sid] ?? null;
                    if ($score === null) {
                        continue; // non saisi ou absent
                    }
                    $parts[$e['kind']][] = $score / $e['scale'] * $scale; // ramené au barème de la classe
                }
                $devoirs = self::mean($parts['devoir']);
                $composition = self::mean($parts['composition']);
                $average = self::weighted([[$devoirs, $weights['devoir']], [$composition, $weights['composition']]]);

                $subjects[$subjectId] = [
                    'devoirs' => self::round($devoirs),
                    'composition' => self::round($composition),
                    'average' => self::round($average),
                    'coefficient' => $coef,
                    'points' => $average === null ? null : self::round($average * $coef),
                ];
                if ($average !== null) {
                    $points += $average * $coef;
                    $coefSum += $coef;
                }
            }

            $students[$sid] = [
                'subjects' => $subjects,
                'points' => $coefSum ? self::round($points) : null,
                'coefficients' => $coefSum,
                'average' => $coefSum ? self::round($points / $coefSum) : null,
                'rank' => null,
                'ex_aequo' => false,
            ];
        }

        // Rangs (classement « olympique » : 1, 2, 2, 4).
        $ranked = array_filter($students, fn ($s) => $s['average'] !== null);
        uasort($ranked, fn ($a, $b) => $b['average'] <=> $a['average']);
        $position = 0;
        $previous = null;
        $rank = 0;
        $counts = array_count_values(array_map(fn ($s) => (string) $s['average'], $ranked));
        foreach ($ranked as $sid => $s) {
            $position++;
            if ($s['average'] !== $previous) {
                $rank = $position;
                $previous = $s['average'];
            }
            $students[$sid]['rank'] = $rank;
            $students[$sid]['ex_aequo'] = $counts[(string) $s['average']] > 1;
        }

        $averages = array_column($ranked, 'average');
        $subjectAverages = [];
        foreach ($coefficients as $subjectId => $coef) {
            $subjectAverages[$subjectId] = self::round(self::mean(array_values(array_filter(
                array_map(fn ($s) => $s['subjects'][$subjectId]['average'], $students),
                fn ($v) => $v !== null
            ))));
        }

        return [
            'students' => $students,
            'class' => [
                'ranked' => count($ranked),
                'average' => self::round(self::mean($averages)),
                'highest' => $averages ? max($averages) : null,
                'lowest' => $averages ? min($averages) : null,
                'subjects' => $subjectAverages,
            ],
        ];
    }

    /** Appréciation selon la moyenne ramenée sur 20. */
    public static function appreciation(?float $average, int $scale, array $thresholds): ?string
    {
        return self::threshold($average, $scale, $thresholds);
    }

    public static function mention(?float $average, int $scale, array $thresholds): ?string
    {
        return self::threshold($average, $scale, $thresholds);
    }

    /** « 1er », « 1re », « 2e »… suivi de « ex aequo » si besoin. */
    public static function rankLabel(?int $rank, bool $exAequo, ?string $gender): string
    {
        if ($rank === null) {
            return 'Non classé';
        }
        $label = $rank === 1 ? ($gender === 'F' ? '1re' : '1er') : $rank.'e';

        return $exAequo ? $label.' ex aequo' : $label;
    }

    private static function threshold(?float $average, int $scale, array $thresholds): ?string
    {
        if ($average === null) {
            return null;
        }
        $on20 = $average / $scale * 20;
        krsort($thresholds);
        foreach ($thresholds as $min => $label) {
            if ($on20 >= $min) {
                return $label;
            }
        }

        return null;
    }

    private static function mean(array $values): ?float
    {
        return $values ? array_sum($values) / count($values) : null;
    }

    /** @param list<array{0: float|null, 1: int|float}> $parts */
    private static function weighted(array $parts): ?float
    {
        $sum = 0.0;
        $weights = 0;
        foreach ($parts as [$value, $weight]) {
            if ($value !== null && $weight > 0) {
                $sum += $value * $weight;
                $weights += $weight;
            }
        }

        return $weights ? $sum / $weights : null;
    }

    private static function round(?float $v): ?float
    {
        return $v === null ? null : round($v, 2);
    }
}
