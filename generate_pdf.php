<?php
// LearnX AI Quiz Gen - PDF export of the current set.

require_once(dirname(__FILE__) . '/../../config.php');
require_once(dirname(__FILE__) . '/lib.php');
require_once($CFG->libdir . '/pdflib.php');

$courseid = required_param('courseid', PARAM_INT);
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
require_login($course);

$context = context_course::instance($course->id);
require_capability('block/learnx_quizgen:generate', $context);

$questions = isset($SESSION->learnx_quizgen[$courseid]) ? $SESSION->learnx_quizgen[$courseid] : [];

if (empty($questions)) {
    redirect(
        new moodle_url('/blocks/learnx_quizgen/generate.php', ['courseid' => $courseid]),
        get_string('error_noquestions', 'block_learnx_quizgen'),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

$pdf = new pdf();
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(15, 15, 15);
$pdf->AddPage();

// Title block, in the school's green.
$pdf->SetTextColor(107, 79, 0);
$pdf->SetFont('helvetica', 'B', 16);
$pdf->Cell(0, 10, get_string('schoolname', 'block_learnx_quizgen'), 0, 1, 'C');
$pdf->SetFont('helvetica', '', 11);
$pdf->Cell(0, 6, format_string($course->fullname), 0, 1, 'C');
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(6);

foreach ($questions as $i => $q) {
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor(107, 79, 0);
    $label = get_string('questionn', 'block_learnx_quizgen', $i + 1);
    $meta = ' [' . block_learnx_quizgen_config::type_label($q['question_type'])
          . ' | ' . core_text::strtoupper($q['difficulty'] ?? '') . ']';
    $pdf->MultiCell(0, 6, $label . $meta, 0, 'L');
    $pdf->SetTextColor(0, 0, 0);

    $pdf->SetFont('helvetica', '', 11);
    $pdf->MultiCell(0, 6, html_entity_decode((string) $q['question_text'], ENT_QUOTES, 'UTF-8'), 0, 'L');

    if (!empty($q['options'])) {
        foreach ($q['options'] as $opt) {
            $pdf->MultiCell(0, 5, '    ' . html_entity_decode((string) $opt, ENT_QUOTES, 'UTF-8'), 0, 'L');
        }
    }

    if (!empty($q['pairs'])) {
        foreach ($q['pairs'] as $pair) {
            $pdf->MultiCell(0, 5, '    ' . $pair['left'] . '  ->  ' . $pair['right'], 0, 'L');
        }
    }

    if (!empty($q['items'])) {
        foreach ($q['items'] as $item) {
            $pdf->MultiCell(0, 5, '    - ' . $item, 0, 'L');
        }
    }

    if (!empty($q['sub_questions'])) {
        foreach ($q['sub_questions'] as $n => $sq) {
            $pdf->MultiCell(0, 5, '    ' . ($n + 1) . '. ' . $sq['question'], 0, 'L');
        }
    }

    $answer = $q['correct_answer'] ?? '';
    if (is_array($answer)) {
        $answer = implode(', ', $answer);
    }
    if (trim((string) $answer) !== '') {
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetTextColor(166, 124, 0);
        $pdf->MultiCell(0, 5, get_string('correctanswer', 'block_learnx_quizgen') . ': '
            . html_entity_decode((string) $answer, ENT_QUOTES, 'UTF-8'), 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
    }

    $pdf->Ln(5);
}

$filename = 'learnx_quiz_course' . $courseid . '_' . date('Ymd_His') . '.pdf';
$pdf->Output($filename, 'D');
exit;
