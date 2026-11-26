<?php
// LearnX AI Quiz Gen - generator and review page.
//
// Handles: generating questions from text or an uploaded document, editing and
// deleting them, importing them into the question bank, and PDF export.
// All AI work happens in PHP via the OpenAI API. No other backend is involved.

require_once(dirname(__FILE__) . '/../../config.php');
require_once(dirname(__FILE__) . '/lib.php');

$courseid = required_param('courseid', PARAM_INT);
$action   = optional_param('action', '', PARAM_ALPHANUMEXT);

$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
require_login($course);

$context = context_course::instance($course->id);
require_capability('block/learnx_quizgen:generate', $context);

$pageurl = new moodle_url('/blocks/learnx_quizgen/generate.php', ['courseid' => $courseid]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pluginname', 'block_learnx_quizgen'));
$PAGE->set_heading($course->fullname);

// Session store: questions live here until imported or exported.
if (!isset($SESSION->learnx_quizgen)) {
    $SESSION->learnx_quizgen = [];
}
if (!isset($SESSION->learnx_quizgen[$courseid])) {
    $SESSION->learnx_quizgen[$courseid] = [];
}

$errormsg = null;
$successmsg = null;
$warnmsg = null;

// ─── Actions that change stored questions ────────────────────────────────────

if ($action === 'delete' && confirm_sesskey()) {
    $index = required_param('index', PARAM_INT);
    if (isset($SESSION->learnx_quizgen[$courseid][$index])) {
        unset($SESSION->learnx_quizgen[$courseid][$index]);
        $SESSION->learnx_quizgen[$courseid] = array_values($SESSION->learnx_quizgen[$courseid]);
        $successmsg = get_string('msg_deleted', 'block_learnx_quizgen');
    }
}

if ($action === 'reset' && confirm_sesskey()) {
    $SESSION->learnx_quizgen[$courseid] = [];
    $successmsg = get_string('msg_cleared', 'block_learnx_quizgen');
}

if ($action === 'saveedit' && confirm_sesskey()) {
    $index = required_param('index', PARAM_INT);
    $newtext = optional_param('question_text', '', PARAM_TEXT);
    $newanswer = optional_param('correct_answer', '', PARAM_TEXT);

    if (isset($SESSION->learnx_quizgen[$courseid][$index])) {
        if (trim($newtext) !== '') {
            $SESSION->learnx_quizgen[$courseid][$index]['question_text'] = trim($newtext);
        }
        if (trim($newanswer) !== '') {
            $existing = $SESSION->learnx_quizgen[$courseid][$index]['correct_answer'];
            // Preserve arrays (multiresponse / ordering) by splitting on commas.
            if (is_array($existing)) {
                $parts = array_filter(array_map('trim', explode(',', $newanswer)), 'strlen');
                $SESSION->learnx_quizgen[$courseid][$index]['correct_answer'] = array_values($parts);
            } else {
                $SESSION->learnx_quizgen[$courseid][$index]['correct_answer'] = trim($newanswer);
            }
        }
        $successmsg = get_string('msg_saved', 'block_learnx_quizgen');
    }
}

// ─── Import into the question bank ───────────────────────────────────────────

if ($action === 'toqbank' && confirm_sesskey()) {
    require_capability('moodle/question:add', $context);

    $questions = $SESSION->learnx_quizgen[$courseid];
    if (empty($questions)) {
        $errormsg = get_string('error_noquestions', 'block_learnx_quizgen');
    } else {
        try {
            $result = block_learnx_quizgen_qbank::import($questions, $course, $context);

            $bankurl = new moodle_url('/question/edit.php', ['courseid' => $courseid]);
            $a = (object) [
                'count'    => $result['count'],
                'category' => $result['category']->name,
                'skipped'  => $result['skipped'],
                'bankurl'  => $bankurl->out(false),
            ];
            if ($result['skipped'] > 0) {
                $warnmsg = get_string('msg_importpartial', 'block_learnx_quizgen', $a);
            } else {
                $successmsg = get_string('msg_imported', 'block_learnx_quizgen', $a);
            }
        } catch (moodle_exception $e) {
            $errormsg = $e->getMessage();
        } catch (\Throwable $e) {
            $errormsg = $e->getMessage();
        }
    }
}

// ─── Generate ────────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'generate' && confirm_sesskey()) {

    $qtype       = required_param('qtype', PARAM_ALPHANUMEXT);
    $numquestions = required_param('numquestions', PARAM_INT);
    $difficulty  = optional_param('difficulty', 'mixed', PARAM_ALPHANUMEXT);
    $doctitle    = optional_param('doc_title', '', PARAM_TEXT);
    $sourcetext  = optional_param('sourcetext', '', PARAM_RAW);
    $replace     = optional_param('replace_previous', 0, PARAM_BOOL);

    try {
        // A document, if uploaded, wins over the pasted text.
        // Test the FILE NAME, not tmp_name: when PHP rejects an upload (it is
        // bigger than upload_max_filesize) it sets an error code and leaves
        // tmp_name empty, which must be reported rather than silently treated
        // as "no document was supplied".
        $hasupload = isset($_FILES['document']) && trim((string) $_FILES['document']['name']) !== '';

        if ($hasupload) {
            $file = $_FILES['document'];
            $uploaderror = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;

            if ($uploaderror === UPLOAD_ERR_INI_SIZE || $uploaderror === UPLOAD_ERR_FORM_SIZE) {
                // PHP itself threw the file away before Moodle ever saw it.
                throw new moodle_exception('error_uploadtoobig', 'block_learnx_quizgen', '',
                    (object) [
                        'name'  => $file['name'],
                        'limit' => ini_get('upload_max_filesize'),
                        'post'  => ini_get('post_max_size'),
                    ]);
            }
            if ($uploaderror === UPLOAD_ERR_PARTIAL) {
                throw new moodle_exception('error_uploadpartial', 'block_learnx_quizgen');
            }
            if ($uploaderror === UPLOAD_ERR_NO_TMP_DIR || $uploaderror === UPLOAD_ERR_CANT_WRITE) {
                throw new moodle_exception('error_uploadserver', 'block_learnx_quizgen', '', $uploaderror);
            }
            if ($uploaderror !== UPLOAD_ERR_OK) {
                throw new moodle_exception('error_uploadcode', 'block_learnx_quizgen', '', $uploaderror);
            }
            if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
                throw new moodle_exception('error_upload', 'block_learnx_quizgen');
            }
            if ($file['size'] > block_learnx_quizgen_document::MAX_BYTES) {
                throw new moodle_exception('error_filetoobig', 'block_learnx_quizgen');
            }

            $extracted = block_learnx_quizgen_document::extract($file['tmp_name'], $file['name']);
            $rawlen = core_text::strlen((string) $extracted);
            $sourcetext = block_learnx_quizgen_document::normalise($extracted);

            // Say what actually went wrong rather than blaming the teacher for
            // not supplying anything.
            if (trim($sourcetext) === '') {
                if ($rawlen > 0) {
                    // Text came out of the file but did not survive cleaning.
                    throw new moodle_exception('error_extractclean', 'block_learnx_quizgen', '', $rawlen);
                }
                throw new moodle_exception('error_extractempty', 'block_learnx_quizgen', '', $file['name']);
            }

            if ($doctitle === '') {
                $doctitle = clean_param(pathinfo($file['name'], PATHINFO_FILENAME), PARAM_TEXT);
            }
            $warnmsg = get_string('msg_extracted', 'block_learnx_quizgen', core_text::strlen($sourcetext));
        } else {
            $rawlen = core_text::strlen((string) $sourcetext);
            $sourcetext = block_learnx_quizgen_document::normalise($sourcetext);

            if (trim($sourcetext) === '' && $rawlen > 0) {
                throw new moodle_exception('error_extractclean', 'block_learnx_quizgen', '', $rawlen);
            }
        }

        if (trim($sourcetext) === '') {
            throw new moodle_exception('error_nosource', 'block_learnx_quizgen');
        }

        $ai = new block_learnx_quizgen_ai();
        $generated = $ai->generate_questions($sourcetext, $qtype, $numquestions, [
            'difficulty'     => $difficulty,
            'document_title' => $doctitle,
        ]);

        if (empty($generated)) {
            $errormsg = get_string('error_nogenerated', 'block_learnx_quizgen');
        } else {
            if ($replace) {
                $SESSION->learnx_quizgen[$courseid] = [];
            }
            foreach ($generated as $g) {
                $SESSION->learnx_quizgen[$courseid][] = $g;
            }
            $a = (object) [
                'count' => count($generated),
                'total' => count($SESSION->learnx_quizgen[$courseid]),
            ];
            $successmsg = get_string('msg_generated', 'block_learnx_quizgen', $a);
            $warnmsg = null;
        }

    } catch (moodle_exception $e) {
        $errormsg = $e->getMessage();
    } catch (\Throwable $e) {
        $errormsg = $e->getMessage();
    }
}

$questions = $SESSION->learnx_quizgen[$courseid];

// ════════════════════════════════════════════════════════════════════════════
//  Output
// ════════════════════════════════════════════════════════════════════════════

echo $OUTPUT->header();
echo html_writer::start_div('learnx-qg');

echo html_writer::tag('h2', get_string('schoolname', 'block_learnx_quizgen'));
echo html_writer::tag('p', get_string('blocktagline', 'block_learnx_quizgen'), ['class' => 'text-muted']);

if ($errormsg) {
    echo $OUTPUT->notification($errormsg, 'error');
}
if ($warnmsg) {
    echo $OUTPUT->notification($warnmsg, 'info');
}
if ($successmsg) {
    echo $OUTPUT->notification($successmsg, 'success');
}

$ai = new block_learnx_quizgen_ai();
if (!$ai->is_configured()) {
    echo $OUTPUT->notification(get_string('error_noapikey', 'block_learnx_quizgen'), 'warning');
    if (has_capability('moodle/site:config', context_system::instance())) {
        echo html_writer::link(
            new moodle_url('/admin/settings.php', ['section' => 'blocksettinglearnx_quizgen']),
            get_string('gotosettings', 'block_learnx_quizgen'), ['class' => 'lqg-btn']);
    }
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

// ─── Generated questions ─────────────────────────────────────────────────────

echo html_writer::start_div('lqg-panel');
echo html_writer::div(
    get_string('generatedquestions', 'block_learnx_quizgen') . ' (' . count($questions) . ')',
    'lqg-panel-head');

if (empty($questions)) {
    echo html_writer::tag('p', get_string('noquestionsyet', 'block_learnx_quizgen'),
        ['class' => 'text-muted']);
} else {
    // Action buttons.
    echo html_writer::start_div('mb-3');

    echo html_writer::link(
        new moodle_url($pageurl, ['action' => 'toqbank', 'sesskey' => sesskey()]),
        get_string('addtoqbank', 'block_learnx_quizgen'),
        [
            'class' => 'lqg-btn',
            'onclick' => 'return confirm("' . get_string('confirm_qbank', 'block_learnx_quizgen') . '");',
        ]);

    echo ' ';
    echo html_writer::link(
        new moodle_url('/blocks/learnx_quizgen/generate_pdf.php', ['courseid' => $courseid]),
        get_string('downloadpdf', 'block_learnx_quizgen'),
        ['class' => 'lqg-btn lqg-btn-outline', 'target' => '_blank']);

    echo ' ';
    echo html_writer::link(
        new moodle_url($pageurl, ['action' => 'reset', 'sesskey' => sesskey()]),
        get_string('clearall', 'block_learnx_quizgen'),
        [
            'class' => 'lqg-btn lqg-btn-danger',
            'onclick' => 'return confirm("' . get_string('confirm_clear', 'block_learnx_quizgen') . '");',
        ]);

    echo html_writer::end_div();

    // The questions themselves.
    $editindex = ($action === 'edit') ? optional_param('index', -1, PARAM_INT) : -1;

    foreach ($questions as $i => $q) {
        $difficulty = $q['difficulty'] ?? 'medium';

        echo html_writer::start_div('lqg-q');

        // Header: number, type badge, difficulty badge, buttons.
        echo html_writer::start_div('lqg-q-head');
        echo html_writer::span(get_string('questionn', 'block_learnx_quizgen', $i + 1), 'lqg-q-num');
        echo html_writer::span(block_learnx_quizgen_config::type_label($q['question_type']), 'lqg-badge');
        echo html_writer::span(core_text::strtoupper($difficulty), 'lqg-badge lqg-badge-' . $difficulty);

        echo html_writer::start_div('ms-auto');
        echo html_writer::link(
            new moodle_url($pageurl, ['action' => 'edit', 'index' => $i]),
            get_string('edit', 'block_learnx_quizgen'),
            ['class' => 'lqg-btn lqg-btn-outline btn-sm']);
        echo ' ';
        echo html_writer::link(
            new moodle_url($pageurl, ['action' => 'delete', 'index' => $i, 'sesskey' => sesskey()]),
            get_string('delete', 'block_learnx_quizgen'),
            [
                'class' => 'lqg-btn lqg-btn-danger btn-sm',
                'onclick' => 'return confirm("' . get_string('confirm_delete', 'block_learnx_quizgen') . '");',
            ]);
        echo html_writer::end_div();
        echo html_writer::end_div();

        // Body.
        echo html_writer::start_div('lqg-q-body');

        if ($editindex === $i) {
            // Inline edit form.
            echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false)]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveedit']);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'index', 'value' => $i]);

            echo html_writer::tag('label', get_string('questiontext', 'block_learnx_quizgen'),
                ['class' => 'lqg-label']);
            echo html_writer::tag('textarea', s($q['question_text']),
                ['name' => 'question_text', 'rows' => 3, 'class' => 'form-control mb-2']);

            $answervalue = is_array($q['correct_answer'])
                ? implode(', ', $q['correct_answer'])
                : (string) $q['correct_answer'];
            echo html_writer::tag('label', get_string('correctanswer', 'block_learnx_quizgen'),
                ['class' => 'lqg-label']);
            echo html_writer::empty_tag('input', [
                'type' => 'text', 'name' => 'correct_answer',
                'value' => s($answervalue), 'class' => 'form-control mb-2',
            ]);

            echo html_writer::empty_tag('input', [
                'type' => 'submit', 'value' => get_string('savechanges', 'block_learnx_quizgen'),
                'class' => 'lqg-btn',
            ]);
            echo ' ';
            echo html_writer::link($pageurl, get_string('cancel', 'block_learnx_quizgen'),
                ['class' => 'lqg-btn lqg-btn-outline']);
            echo html_writer::end_tag('form');

        } else {
            // Read-only display.
            echo html_writer::tag('p', format_text($q['question_text'], FORMAT_PLAIN));

            if (!empty($q['options'])) {
                echo html_writer::div(get_string('options', 'block_learnx_quizgen'), 'lqg-label');
                foreach ($q['options'] as $opt) {
                    echo html_writer::div(s($opt), 'lqg-opt');
                }
            }

            if (!empty($q['pairs'])) {
                echo html_writer::div(get_string('pairs', 'block_learnx_quizgen'), 'lqg-label');
                foreach ($q['pairs'] as $pair) {
                    echo html_writer::div(
                        s($pair['left']) . ' <span class="lqg-arrow">&rarr;</span> ' . s($pair['right']),
                        'lqg-pair');
                }
            }

            if (!empty($q['items'])) {
                echo html_writer::div(get_string('items', 'block_learnx_quizgen'), 'lqg-label');
                foreach ($q['items'] as $item) {
                    echo html_writer::div(s($item), 'lqg-opt');
                }
            }

            if (!empty($q['sub_questions'])) {
                echo html_writer::div(get_string('subquestions', 'block_learnx_quizgen'), 'lqg-label');
                foreach ($q['sub_questions'] as $n => $sq) {
                    echo html_writer::div(
                        ($n + 1) . '. ' . s($sq['question'])
                        . ($sq['answer'] !== '' ? ' <span class="lqg-correct">(' . s($sq['answer']) . ')</span>' : ''),
                        'lqg-opt');
                }
            }

            $answer = $q['correct_answer'] ?? '';
            if (is_array($answer)) {
                $answer = implode(', ', $answer);
            }
            if (trim((string) $answer) !== '') {
                echo html_writer::div(
                    html_writer::span(get_string('correctanswer', 'block_learnx_quizgen') . ': ', 'lqg-label')
                    . html_writer::span(s($answer), 'lqg-correct'),
                    'mt-2');
            }
        }

        echo html_writer::end_div();
        echo html_writer::end_div();
    }
}
echo html_writer::end_div();

// ─── Generation form ─────────────────────────────────────────────────────────

echo html_writer::start_div('lqg-panel');
echo html_writer::div(get_string('generatenew', 'block_learnx_quizgen'), 'lqg-panel-head');

echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => $pageurl->out(false),
    'enctype' => 'multipart/form-data',
    'id' => 'lqg-genform',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'generate']);

// Source text.
echo html_writer::start_div('mb-3');
echo html_writer::tag('label', get_string('sourcetext', 'block_learnx_quizgen'),
    ['class' => 'lqg-label', 'for' => 'lqg-sourcetext']);
echo html_writer::tag('textarea', '', [
    'name' => 'sourcetext', 'id' => 'lqg-sourcetext', 'rows' => 8, 'class' => 'form-control',
    'placeholder' => get_string('sourceplaceholder', 'block_learnx_quizgen'),
]);
echo html_writer::end_div();

// Document upload.
echo html_writer::start_div('mb-3');
echo html_writer::tag('label', get_string('orupload', 'block_learnx_quizgen'),
    ['class' => 'lqg-label', 'for' => 'lqg-document']);
echo html_writer::empty_tag('input', [
    'type' => 'file', 'name' => 'document', 'id' => 'lqg-document',
    'accept' => '.pdf,.docx,.txt', 'class' => 'form-control',
]);
echo html_writer::div(get_string('supportedformats', 'block_learnx_quizgen'), 'text-muted small mt-1');
echo html_writer::end_div();

echo html_writer::start_div('row');

// Question type, grouped.
echo html_writer::start_div('col-md-4 mb-3');
echo html_writer::tag('label', get_string('questiontype', 'block_learnx_quizgen'),
    ['class' => 'lqg-label', 'for' => 'lqg-qtype']);
// Build the menu markup explicitly. Every one of the nine types is listed under
// its heading, in the same order and with the same labels as the LearnX generator.
$typesbygroup = ['basic' => [], 'advanced' => [], 'extended' => []];
foreach (block_learnx_quizgen_config::types() as $key => $def) {
    $typesbygroup[$def['group']][$key] = block_learnx_quizgen_config::type_label($key);
}

$selectedtype = optional_param('qtype', 'multichoice', PARAM_ALPHANUMEXT);

$selecthtml = '<select name="qtype" id="lqg-qtype" class="form-control custom-select">';
foreach (['basic', 'advanced', 'extended'] as $group) {
    if (empty($typesbygroup[$group])) {
        continue;
    }
    $selecthtml .= '<optgroup label="' . s(block_learnx_quizgen_config::group_label($group)) . '">';
    foreach ($typesbygroup[$group] as $key => $label) {
        $selecthtml .= '<option value="' . s($key) . '"'
            . ($key === $selectedtype ? ' selected="selected"' : '') . '>'
            . s($label) . '</option>';
    }
    $selecthtml .= '</optgroup>';
}
$selecthtml .= '</select>';
echo $selecthtml;
echo html_writer::end_div();

// Number of questions.
echo html_writer::start_div('col-md-2 mb-3');
$max = block_learnx_quizgen_config::max_questions();
echo html_writer::tag('label', get_string('numquestions', 'block_learnx_quizgen'),
    ['class' => 'lqg-label', 'for' => 'lqg-num']);
echo html_writer::empty_tag('input', [
    'type' => 'number', 'name' => 'numquestions', 'id' => 'lqg-num',
    'value' => 5, 'min' => 1, 'max' => $max, 'class' => 'form-control',
]);
echo html_writer::div(get_string('maxn', 'block_learnx_quizgen', $max), 'text-muted small mt-1');
echo html_writer::end_div();

// Difficulty.
echo html_writer::start_div('col-md-3 mb-3');
echo html_writer::tag('label', get_string('difficulty', 'block_learnx_quizgen'),
    ['class' => 'lqg-label', 'for' => 'lqg-diff']);
echo html_writer::select(block_learnx_quizgen_config::difficulties(), 'difficulty', 'mixed', false,
    ['id' => 'lqg-diff', 'class' => 'form-control custom-select']);
echo html_writer::end_div();

echo html_writer::end_div(); // row.

// Append or replace.
echo html_writer::start_div('mb-3');
echo html_writer::empty_tag('input', [
    'type' => 'checkbox', 'name' => 'replace_previous', 'id' => 'lqg-replace', 'value' => 1,
]);
echo ' ';
echo html_writer::tag('label', get_string('replaceprevious', 'block_learnx_quizgen'),
    ['for' => 'lqg-replace']);
echo html_writer::end_div();

echo html_writer::empty_tag('input', [
    'type' => 'submit', 'value' => get_string('generatebutton', 'block_learnx_quizgen'),
    'class' => 'lqg-btn',
]);
echo html_writer::div(get_string('generatehint', 'block_learnx_quizgen'), 'text-muted small mt-2');

echo html_writer::end_tag('form');
echo html_writer::end_div();

echo html_writer::end_div(); // learnx-qg.
echo $OUTPUT->footer();
