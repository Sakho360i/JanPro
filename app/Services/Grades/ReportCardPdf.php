<?php

namespace App\Services\Grades;

use App\Enums\Cycle;
use App\Models\Student;
use App\Models\TermValidation;
use App\Support\Note;
use App\Support\PdfWriter;

/** Bulletins trimestriels en PDF : une page par élève. */
class ReportCardPdf
{
    private const GREEN = [13, 107, 71];

    private const DARK = [15, 58, 44];

    private const MUTED = [107, 107, 102];

    private const LINE = [215, 210, 200];

    private const HEAD = [245, 242, 236];

    /** @param iterable<Student> $students */
    public static function render(TermResults $results, iterable $students, ?TermValidation $validation): string
    {
        $pdf = new PdfWriter('Bulletins '.$results->classroom->name.' - '.$results->term->label);
        foreach ($students as $student) {
            $pdf->addPage();
            self::page($pdf, $results, $student, $validation);
        }

        return $pdf->output();
    }

    private static function page(PdfWriter $pdf, TermResults $r, Student $student, ?TermValidation $validation): void
    {
        $left = 40;
        $right = PdfWriter::WIDTH - 40;
        $scale = $r->scale;
        $data = $r->forStudent($student->id);

        // En-tête de l'école.
        $pdf->text($left, 52, config('jangpro.school.name'), 15, true, 'left', self::DARK);
        $pdf->text($left, 68, config('jangpro.school.city').' · Sénégal', 9, false, 'left', self::MUTED);
        $pdf->text($right, 52, 'Année scolaire '.$r->term->schoolYear?->label, 10, true, 'right', self::DARK);
        $pdf->text($right, 68, $r->classroom->cycle === Cycle::Elementaire ? 'Enseignement élémentaire' : 'Enseignement moyen et secondaire', 9, false, 'right', self::MUTED);

        $pdf->rect($left, 84, $right - $left, 28, self::DARK, null);
        $pdf->text($left + 12, 102, 'BULLETIN DE NOTES · '.mb_strtoupper($r->term->label), 12, true, 'left', [255, 255, 255]);
        if (! $validation) {
            $pdf->text($right - 12, 102, 'PROVISOIRE · NON VALIDÉ', 10, true, 'right', [242, 182, 50]);
        }

        // Identité de l'élève.
        $y = 134;
        $pdf->text($left, $y, 'Élève', 8, false, 'left', self::MUTED);
        $pdf->text($left, $y + 14, mb_strtoupper($student->last_name).' '.$student->first_name, 12, true);
        $pdf->text($left + 250, $y, 'Matricule', 8, false, 'left', self::MUTED);
        $pdf->text($left + 250, $y + 14, $student->matricule, 10);
        $pdf->text($left + 360, $y, 'Classe', 8, false, 'left', self::MUTED);
        $pdf->text($left + 360, $y + 14, $r->classroom->name.' · '.$r->students->count().' élèves', 10);
        if ($student->birth_date) {
            $pdf->text($left, $y + 30, ($student->gender === 'F' ? 'Née' : 'Né').' le '.$student->birth_date->format('d/m/Y'), 9, false, 'left', self::MUTED);
        }

        // Tableau des matières.
        $cols = ['devoirs' => 255, 'composition' => 303, 'average' => 351, 'coef' => 381, 'points' => 423, 'class' => 468];
        $y = 182;
        $rowH = 20;
        $pdf->rect($left, $y, $right - $left, $rowH, self::HEAD, self::LINE);
        $pdf->text($left + 6, $y + 13, 'Matière', 8, true, 'left', self::MUTED);
        $pdf->text($cols['devoirs'], $y + 13, 'Devoirs', 8, true, 'right', self::MUTED);
        $pdf->text($cols['composition'], $y + 13, 'Compo.', 8, true, 'right', self::MUTED);
        $pdf->text($cols['average'], $y + 13, 'Moyenne', 8, true, 'right', self::MUTED);
        $pdf->text($cols['coef'], $y + 13, 'Coef.', 8, true, 'right', self::MUTED);
        $pdf->text($cols['points'], $y + 13, 'Points', 8, true, 'right', self::MUTED);
        $pdf->text($cols['class'], $y + 13, 'Moy. cl.', 8, true, 'right', self::MUTED);
        $pdf->text(478, $y + 13, 'Appréciation', 8, true, 'left', self::MUTED);
        $y += $rowH;

        foreach ($r->subjects as $cs) {
            $s = $data['subjects'][$cs->subject_id] ?? null;
            $pdf->rect($left, $y, $right - $left, $rowH, null, self::LINE);
            $pdf->text($left + 6, $y + 13, $cs->subject->name, 9.5);
            $pdf->text($cols['devoirs'], $y + 13, Note::format($s['devoirs'] ?? null), 9.5, false, 'right');
            $pdf->text($cols['composition'], $y + 13, Note::format($s['composition'] ?? null), 9.5, false, 'right');
            $pdf->text($cols['average'], $y + 13, Note::format($s['average'] ?? null), 9.5, true, 'right');
            $pdf->text($cols['coef'], $y + 13, (string) $cs->coefficient, 9.5, false, 'right');
            $pdf->text($cols['points'], $y + 13, Note::format($s['points'] ?? null), 9.5, false, 'right');
            $pdf->text($cols['class'], $y + 13, Note::format($r->results['class']['subjects'][$cs->subject_id] ?? null), 9, false, 'right', self::MUTED);
            $pdf->text(478, $y + 13, (string) $r->appreciation($s['average'] ?? null), 8, false, 'left', self::MUTED);
            $y += $rowH;
        }
        $pdf->rect($left, $y, $right - $left, $rowH, self::HEAD, self::LINE);
        $pdf->text($left + 6, $y + 13, 'Total', 9.5, true);
        $pdf->text($cols['coef'], $y + 13, (string) ($data['coefficients'] ?? 0), 9.5, true, 'right');
        $pdf->text($cols['points'], $y + 13, Note::format($data['points'] ?? null), 9.5, true, 'right');
        $y += $rowH + 22;

        // Synthèse.
        $average = $data['average'] ?? null;
        $boxH = 92;
        $pdf->rect($left, $y, 250, $boxH, [227, 240, 233], null);
        $pdf->text($left + 14, $y + 20, 'Moyenne générale', 9, false, 'left', self::DARK);
        $pdf->text($left + 14, $y + 46, Note::format($average).' / '.$scale, 22, true, 'left', self::GREEN);
        $rank = GradeCalculator::rankLabel($data['rank'] ?? null, $data['ex_aequo'] ?? false, $student->gender);
        $pdf->text($left + 14, $y + 68, 'Rang : '.$rank.($data['rank'] ?? null ? ' sur '.$r->results['class']['ranked'] : ''), 11, true, 'left', self::DARK);
        $mention = $r->mention($average);
        if ($mention) {
            $pdf->text($left + 14, $y + 84, 'Distinction : '.$mention, 9, true, 'left', self::GREEN);
        }

        $x2 = $left + 270;
        $class = $r->results['class'];
        $pdf->text($x2, $y + 20, 'Moyenne de la classe', 9, false, 'left', self::MUTED);
        $pdf->text($right, $y + 20, Note::format($class['average']).' / '.$scale, 9, true, 'right');
        $pdf->text($x2, $y + 38, 'Plus forte moyenne', 9, false, 'left', self::MUTED);
        $pdf->text($right, $y + 38, Note::format($class['highest']).' / '.$scale, 9, true, 'right');
        $pdf->text($x2, $y + 56, 'Plus faible moyenne', 9, false, 'left', self::MUTED);
        $pdf->text($right, $y + 56, Note::format($class['lowest']).' / '.$scale, 9, true, 'right');
        $pdf->text($x2, $y + 80, 'Appréciation : '.($r->appreciation($average) ?? 'non évalué'), 10, true, 'left', self::DARK);
        $y += $boxH + 40;

        // Signatures.
        $pdf->text($left, $y, 'Le directeur', 9, true);
        $pdf->text($left + 270, $y, 'Signature du parent ou tuteur', 9, true);
        if ($validation) {
            $pdf->text($left, $y + 14, 'Résultats validés le '.$validation->validated_at->format('d/m/Y'), 8, false, 'left', self::MUTED);
        }
        $pdf->line($left, $y + 60, $left + 200, $y + 60, 0.5, self::LINE);
        $pdf->line($left + 270, $y + 60, $right, $y + 60, 0.5, self::LINE);

        $pdf->line($left, 800, $right, 800, 0.5, self::LINE);
        $pdf->text($left, 814, 'JàngPro · prototype, données fictives. Barème sur '.$scale.'. Moyenne de matière : moyenne des devoirs et composition (pondération '.implode('/', config('notes.weights')).').', 7, false, 'left', self::MUTED);
    }
}
