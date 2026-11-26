<?php
// LearnX AI Quiz Gen - command line self test.
//
// Verifies the whole pipeline without a browser: settings -> API key -> OpenAI
// connectivity -> question generation -> (optionally) question bank import.
//
// Usage, from the Moodle root:
//   sudo -u www-data php blocks/learnx_quizgen/cli/test.php
//   sudo -u www-data php blocks/learnx_quizgen/cli/test.php --type=matching --num=3
//   sudo -u www-data php blocks/learnx_quizgen/cli/test.php --courseid=71 --import
//   sudo -u www-data php blocks/learnx_quizgen/cli/test.php --help

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/../lib.php');

list($options, $unrecognised) = cli_get_params(
    [
        'help'       => false,
        'type'       => 'multichoice',
        'num'        => 2,
        'difficulty' => 'mixed',
        'grade'      => '',
        'courseid'   => 0,
        'import'     => false,
        'text'       => '',
        'settings'   => false,
    ],
    [
        'h' => 'help',
        't' => 'type',
        'n' => 'num',
        'd' => 'difficulty',
        'c' => 'courseid',
    ]
);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}

if ($options['help']) {
    echo "
LearnX AI Quiz Gen - self test

Options:
  -h, --help            Show this help.
      --settings        Print the current plugin settings and exit.
  -t, --type=TYPE       Question type. Default: multichoice.
                        multichoice|multiresponse|truefalse|shortanswer|essay
                        matching|fillinblank|casestudy|ordering
  -n, --num=N           How many questions to generate. Default: 2.
  -d, --difficulty=D    easy|medium|hard|mixed. Default: mixed.
      --grade=G         grade7..grade12. Optional.
      --text='...'      Custom source text. Defaults to a built in sample.
  -c, --courseid=ID     Course to import into (needed with --import).
      --import          Also import the generated questions into that course's
                        question bank. Writes real data - use a test course.

Examples:
  php blocks/learnx_quizgen/cli/test.php --settings
  php blocks/learnx_quizgen/cli/test.php -t=matching -n=3
  php blocks/learnx_quizgen/cli/test.php -c=71 --import
";
    exit(0);
}

function eq_line($char = '-') {
    echo str_repeat($char, 70) . "\n";
}
function eq_ok($msg)   { echo "  [ OK ]   " . $msg . "\n"; }
function eq_fail($msg) { echo "  [ FAIL ] " . $msg . "\n"; }
function eq_info($msg) { echo "  [ .. ]   " . $msg . "\n"; }

eq_line('=');
echo " LearnX AI Quiz Gen - self test\n";
eq_line('=');

// ── 1. Is the plugin installed? ─────────────────────────────────────────────
echo "\n1. Plugin installation\n";
$installed = get_config('block_learnx_quizgen', 'version');
if (empty($installed)) {
    eq_fail('Not installed. Run: php admin/cli/upgrade.php');
    exit(1);
}
eq_ok('Installed, version ' . $installed);

// ── 2. Settings ─────────────────────────────────────────────────────────────
echo "\n2. Settings\n";
$apikey  = (string) get_config('block_learnx_quizgen', 'apikey');
$model   = (string) get_config('block_learnx_quizgen', 'model');
$apiurl  = (string) get_config('block_learnx_quizgen', 'apiurl');
$maxq    = (string) get_config('block_learnx_quizgen', 'maxquestions');
$batch   = (string) get_config('block_learnx_quizgen', 'batchsize');
$timeout = (string) get_config('block_learnx_quizgen', 'timeout');

eq_info('model          : ' . ($model ?: '(default gpt-4o-mini)'));
eq_info('apiurl         : ' . ($apiurl ?: '(default)'));
eq_info('maxquestions   : ' . ($maxq ?: '(default 50)'));
eq_info('batchsize      : ' . ($batch ?: '(default 10)'));
eq_info('timeout        : ' . ($timeout ?: '(default 120)'));

if (trim($apikey) === '') {
    eq_fail('API key is NOT set.');
    echo "\n  Set it in the browser under:\n"
       . "    Site administration > Plugins > Blocks > LearnX AI Quiz Gen\n"
       . "  or from the command line:\n"
       . "    php admin/cli/cfg.php --component=block_learnx_quizgen --name=apikey --set=sk-YOURKEY\n";
    exit(1);
}
// Never print the key itself.
eq_ok('API key is set (' . core_text::strlen($apikey) . ' chars, ends "'
    . core_text::substr($apikey, -4) . '")');

if ($options['settings']) {
    echo "\nSettings only, stopping here.\n";
    exit(0);
}

// ── 3. Question type validity ───────────────────────────────────────────────
echo "\n3. Question type\n";
$type = $options['type'];
if (!block_learnx_quizgen_config::is_valid_type($type)) {
    eq_fail('Unknown type "' . $type . '". Valid types: '
        . implode(', ', array_keys(block_learnx_quizgen_config::types())));
    exit(1);
}
eq_ok($type . ' -> ' . block_learnx_quizgen_config::type_label($type));

// ── 4. Generate ─────────────────────────────────────────────────────────────
echo "\n4. Generation\n";

$sample = "Photosynthesis is the process by which green plants make their own food. "
    . "It takes place mainly in the leaves, inside organelles called chloroplasts, which "
    . "contain the green pigment chlorophyll. Chlorophyll absorbs light energy from the sun. "
    . "The plant takes in carbon dioxide from the air through small pores called stomata, and "
    . "absorbs water from the soil through its roots. Using light energy, the plant converts "
    . "carbon dioxide and water into glucose, which stores chemical energy, and oxygen, which "
    . "is released into the atmosphere as a waste product. The glucose is used for respiration "
    . "or converted into starch for storage. Photosynthesis is therefore the foundation of most "
    . "food chains, and it is also the main source of atmospheric oxygen.";

$text = trim($options['text']) !== '' ? $options['text'] : $sample;
$num  = (int) $options['num'];

eq_info('source text    : ' . core_text::strlen($text) . ' chars');
eq_info('requesting     : ' . $num . ' x ' . $type . ' (' . $options['difficulty'] . ')');
eq_info('calling OpenAI, please wait...');

$start = microtime(true);
try {
    $ai = new block_learnx_quizgen_ai();
    if (!$ai->is_configured()) {
        eq_fail('AI client reports it is not configured.');
        exit(1);
    }
    $questions = $ai->generate_questions($text, $type, $num, [
        'difficulty'  => $options['difficulty'],
        'grade_level' => $options['grade'],
    ]);
} catch (Throwable $e) {
    eq_fail('Generation failed: ' . $e->getMessage());
    echo "\n  Common causes:\n"
       . "    - Wrong or expired API key\n"
       . "    - No credit on the OpenAI account\n"
       . "    - The server cannot reach api.openai.com (firewall / security group)\n"
       . "    - A proxy is needed: set \$CFG->proxyhost in config.php\n";
    exit(1);
}
$elapsed = round(microtime(true) - $start, 1);

if (empty($questions)) {
    eq_fail('The API responded but returned no usable questions.');
    exit(1);
}
eq_ok('Generated ' . count($questions) . ' question(s) in ' . $elapsed . 's');

// ── 5. Show what came back ──────────────────────────────────────────────────
echo "\n5. Generated questions\n";
eq_line();
foreach ($questions as $i => $q) {
    echo ($i + 1) . '. [' . $q['question_type'] . ' | ' . $q['difficulty'] . '] '
        . $q['question_text'] . "\n";

    if (!empty($q['options'])) {
        foreach ($q['options'] as $opt) {
            echo '     ' . $opt . "\n";
        }
    }
    if (!empty($q['pairs'])) {
        foreach ($q['pairs'] as $p) {
            echo '     ' . $p['left'] . '  ->  ' . $p['right'] . "\n";
        }
    }
    if (!empty($q['items'])) {
        foreach ($q['items'] as $item) {
            echo '     - ' . $item . "\n";
        }
    }
    if (!empty($q['sub_questions'])) {
        foreach ($q['sub_questions'] as $n => $sq) {
            echo '     ' . ($n + 1) . '. ' . $sq['question'] . "\n";
        }
    }
    $ans = $q['correct_answer'];
    if (is_array($ans)) {
        $ans = implode(', ', $ans);
    }
    if (trim((string) $ans) !== '') {
        echo '     Answer: ' . $ans . "\n";
    }
    echo "\n";
}
eq_line();

// ── 6. XML conversion (always safe - no database writes) ────────────────────
echo "\n6. Moodle XML conversion\n";
try {
    list($xml, $converted, $skipped) = block_learnx_quizgen_qbank::build_xml($questions);
    eq_ok('Converted ' . $converted . ', skipped ' . $skipped
        . ' (' . strlen($xml) . ' bytes of XML)');
    if ($skipped > 0) {
        eq_fail($skipped . ' question(s) could not be converted - check the output above.');
    }
} catch (Throwable $e) {
    eq_fail('XML conversion failed: ' . $e->getMessage());
    exit(1);
}

// ── 7. Optional: real import into a course question bank ────────────────────
echo "\n7. Question bank import\n";
if (empty($options['import'])) {
    eq_info('Skipped. Add --import --courseid=ID to test the real import.');
} else {
    $courseid = (int) $options['courseid'];
    if ($courseid <= 0) {
        eq_fail('--import needs --courseid=ID');
        exit(1);
    }
    $course = $DB->get_record('course', ['id' => $courseid]);
    if (!$course) {
        eq_fail('No course with id ' . $courseid);
        exit(1);
    }
    $context = context_course::instance($course->id);
    eq_info('Importing into: ' . $course->fullname);

    // Show which context the questions will land in - this is the Moodle 5 bit.
    $qcontext = block_learnx_quizgen_qbank::resolve_context($course, $context);
    eq_info('Target context : id ' . $qcontext->id
        . ' (level ' . $qcontext->contextlevel . ', '
        . ($qcontext->contextlevel == CONTEXT_MODULE ? 'CONTEXT_MODULE - Moodle 5 question bank' : 'CONTEXT_COURSE')
        . ')');

    try {
        $result = block_learnx_quizgen_qbank::import($questions, $course, $context);
        eq_ok('Imported ' . $result['count'] . ' question(s) into category "'
            . $result['category']->name . '"');
        echo "\n  Review them at:\n    "
            . (new moodle_url('/question/edit.php', ['courseid' => $courseid]))->out(false) . "\n";
    } catch (Throwable $e) {
        eq_fail('Import failed: ' . $e->getMessage());
        if (!empty($e->debuginfo)) {
            echo "\n  Debug info:\n  " . $e->debuginfo . "\n";
        }
        exit(1);
    }
}

echo "\n";
eq_line('=');
echo " All checks passed.\n";
eq_line('=');
exit(0);
