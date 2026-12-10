<?php

namespace Tests\Unit;

use App\Services\Grades\GradeCalculator;
use App\Support\Note;
use PHPUnit\Framework\TestCase;

class GradeCalculatorTest extends TestCase
{
    private const WEIGHTS = ['devoir' => 1, 'composition' => 1];

    private function evals(): array
    {
        return [
            ['id' => 1, 'subject_id' => 10, 'kind' => 'devoir', 'scale' => 20],
            ['id' => 2, 'subject_id' => 10, 'kind' => 'devoir', 'scale' => 20],
            ['id' => 3, 'subject_id' => 10, 'kind' => 'composition', 'scale' => 20],
            ['id' => 4, 'subject_id' => 20, 'kind' => 'composition', 'scale' => 20],
        ];
    }

    public function test_subject_average_is_mean_of_homework_average_and_composition(): void
    {
        // Maths (coef 4) : devoirs 10 et 14 → 12 ; compo 16 → (12 + 16) / 2 = 14.
        // Français (coef 2) : compo 8 seulement → 8. Générale = (14×4 + 8×2) / 6 = 12.
        $r = GradeCalculator::compute([1], [10 => 4, 20 => 2], $this->evals(), [1 => [1 => 10.0], 2 => [1 => 14.0], 3 => [1 => 16.0], 4 => [1 => 8.0]], 20, self::WEIGHTS);
        $s = $r['students'][1];

        $this->assertSame(12.0, $s['subjects'][10]['devoirs']);
        $this->assertSame(14.0, $s['subjects'][10]['average']);
        $this->assertSame(56.0, $s['subjects'][10]['points']);
        $this->assertSame(8.0, $s['subjects'][20]['average']);
        $this->assertSame(12.0, $s['average']);
        $this->assertSame(1, $s['rank']);
    }

    public function test_missing_subject_is_left_out_of_the_general_average(): void
    {
        $r = GradeCalculator::compute([1], [10 => 4, 20 => 2], $this->evals(), [3 => [1 => 15.0]], 20, self::WEIGHTS);

        $this->assertSame(15.0, $r['students'][1]['average']);
        $this->assertSame(4, $r['students'][1]['coefficients']);
        $this->assertNull($r['students'][1]['subjects'][20]['average']);
    }

    public function test_ranks_with_ties_and_unranked_students(): void
    {
        $scores = [3 => [1 => 12.0, 2 => 15.0, 3 => 12.0, 4 => 9.0]];
        $r = GradeCalculator::compute([1, 2, 3, 4, 5], [10 => 1], $this->evals(), $scores, 20, self::WEIGHTS);

        $this->assertSame(1, $r['students'][2]['rank']);
        $this->assertSame(2, $r['students'][1]['rank']);
        $this->assertSame(2, $r['students'][3]['rank']);
        $this->assertTrue($r['students'][3]['ex_aequo']);
        $this->assertSame(4, $r['students'][4]['rank']);
        $this->assertNull($r['students'][5]['rank']); // aucune note : non classé
        $this->assertSame(4, $r['class']['ranked']);
        $this->assertSame(15.0, $r['class']['highest']);
        $this->assertSame(9.0, $r['class']['lowest']);
        $this->assertSame(12.0, $r['class']['average']);
    }

    public function test_scores_are_brought_to_the_class_scale(): void
    {
        $evals = [['id' => 1, 'subject_id' => 10, 'kind' => 'composition', 'scale' => 20]];
        $r = GradeCalculator::compute([1], [10 => 1], $evals, [1 => [1 => 15.0]], 10, self::WEIGHTS);

        $this->assertSame(7.5, $r['students'][1]['average']);
    }

    public function test_labels(): void
    {
        $thresholds = [16 => 'Très bien', 14 => 'Bien', 12 => 'Assez bien', 10 => 'Passable', 8 => 'Insuffisant', 0 => 'Très insuffisant'];
        $this->assertSame('Assez bien', GradeCalculator::appreciation(12.5, 20, $thresholds));
        $this->assertSame('Bien', GradeCalculator::appreciation(7.0, 10, $thresholds)); // 7/10 = 14/20
        $this->assertNull(GradeCalculator::appreciation(null, 20, $thresholds));
        $this->assertSame('1re', GradeCalculator::rankLabel(1, false, 'F'));
        $this->assertSame('1er ex aequo', GradeCalculator::rankLabel(1, true, 'M'));
        $this->assertSame('3e', GradeCalculator::rankLabel(3, false, 'F'));
        $this->assertSame('Non classé', GradeCalculator::rankLabel(null, false, 'M'));
    }

    public function test_note_parsing_and_formatting(): void
    {
        $this->assertSame(['score' => 14.5], Note::parse('14,5'));
        $this->assertSame(['score' => 7.25], Note::parse(' 7.25 '));
        $this->assertSame(['absent' => true], Note::parse('ABS'));
        $this->assertSame(['empty' => true], Note::parse(''));
        $this->assertArrayHasKey('invalid', Note::parse('-3'));
        $this->assertArrayHasKey('invalid', Note::parse('12,555'));
        $this->assertArrayHasKey('invalid', Note::parse('abc'));
        $this->assertSame('14,5', Note::format(14.5));
        $this->assertSame('12', Note::format(12.0));
        $this->assertSame('11,8', Note::format(11.83, 1));
        $this->assertSame('—', Note::format(null));
    }
}
