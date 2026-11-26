<?php
// LearnX AI Quiz Gen - core library.
//
// This plugin talks to the OpenAI API directly from PHP. There is no Python
// service, no local endpoint and no other external dependency.
//
// Classes:
//   block_learnx_quizgen_config    - question types, difficulty and grade data
//   block_learnx_quizgen_ai        - the OpenAI client + prompt building
//   block_learnx_quizgen_document  - text extraction from PDF / DOCX / TXT
//   block_learnx_quizgen_qbank     - conversion to Moodle XML + bank import

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');

/**
 * Question type, difficulty and grade level definitions.
 */
class block_learnx_quizgen_config {

    /** Maximum characters of source text sent to the model. */
    const MAX_SOURCE = 100000;
    /** Minimum characters of source text. */
    const MIN_SOURCE = 50;

    /**
     * All supported question types.
     *
     * 'schema'  - what the model must return for this type.
     * 'example' - a worked example, given to the model verbatim.
     */
    public static function types() {
        return [
            'multichoice' => [
                'group'  => 'basic',
                'desc'   => 'single correct answer multiple choice',
                'schema' => "- \"options\": array of exactly 4 strings labelled 'A)', 'B)', 'C)', 'D)'\n"
                          . "- \"correct_answer\": a single letter, one of 'A','B','C','D'",
                'example' => [
                    'question_text' => 'Which layer of the atmosphere contains the ozone layer?',
                    'options' => ['A) Troposphere', 'B) Stratosphere', 'C) Mesosphere', 'D) Thermosphere'],
                    'correct_answer' => 'B',
                    'difficulty' => 'medium',
                ],
            ],
            'truefalse' => [
                'group'  => 'basic',
                'desc'   => 'true or false question',
                'schema' => "- NO \"options\" field\n"
                          . "- \"correct_answer\": the string \"true\" or the string \"false\" (lowercase)",
                'example' => [
                    'question_text' => 'The Earth orbits the Sun.',
                    'correct_answer' => 'true',
                    'difficulty' => 'easy',
                ],
            ],
            'shortanswer' => [
                'group'  => 'basic',
                'desc'   => 'short answer question (one correct word or short phrase)',
                'schema' => "- NO \"options\" field\n"
                          . "- \"correct_answer\": the expected answer string (keep it short)\n"
                          . "- \"acceptable_answers\": optional array of other acceptable spellings",
                'example' => [
                    'question_text' => 'What gas do plants absorb during photosynthesis?',
                    'correct_answer' => 'Carbon dioxide',
                    'acceptable_answers' => ['CO2', 'carbon dioxide'],
                    'difficulty' => 'easy',
                ],
            ],
            'multiresponse' => [
                'group'  => 'advanced',
                'desc'   => 'multiple response question (select all that apply)',
                'schema' => "- \"options\": array of 5 to 6 strings labelled 'A)', 'B)', 'C)', ...\n"
                          . "- \"correct_answer\": array of letters, e.g. [\"A\", \"C\"] (at least two)",
                'example' => [
                    'question_text' => 'Which of the following are noble gases?',
                    'options' => ['A) Helium', 'B) Oxygen', 'C) Neon', 'D) Nitrogen', 'E) Argon'],
                    'correct_answer' => ['A', 'C', 'E'],
                    'difficulty' => 'medium',
                ],
            ],
            'matching' => [
                'group'  => 'advanced',
                'desc'   => 'matching question (match each item to its correct partner)',
                'schema' => "- NO \"options\" field\n"
                          . "- \"pairs\": array of 4 to 5 objects, each {\"left\": \"...\", \"right\": \"...\"}\n"
                          . "- Each \"left\" is a short term drawn from the text; each \"right\" is its\n"
                          . "  correct definition or description. Keep both sides short.\n"
                          . "- Every pair must come from the provided text.\n"
                          . "- Never reuse the same \"right\" value for two different \"left\" values.",
                'example' => [
                    'question_text' => 'Match each organelle to its function.',
                    'pairs' => [
                        ['left' => 'Mitochondria', 'right' => 'Releases energy from glucose'],
                        ['left' => 'Chloroplast', 'right' => 'Carries out photosynthesis'],
                        ['left' => 'Nucleus', 'right' => 'Stores genetic material'],
                        ['left' => 'Ribosome', 'right' => 'Builds proteins'],
                    ],
                    'difficulty' => 'medium',
                ],
            ],
            'fillinblank' => [
                'group'  => 'advanced',
                'desc'   => 'fill in the blank question',
                'schema' => "- Put the blank in \"question_text\" as exactly five underscores: _____\n"
                          . "- NO \"options\" field\n"
                          . "- \"correct_answer\": the word or phrase that fills the blank",
                'example' => [
                    'question_text' => 'The _____ is the largest planet in the solar system.',
                    'correct_answer' => 'Jupiter',
                    'difficulty' => 'easy',
                ],
            ],
            'essay' => [
                'group'  => 'extended',
                'desc'   => 'open-ended essay question requiring an extended explanation',
                'schema' => "- NO \"options\" field\n"
                          . "- \"correct_answer\": a concise model answer for the teacher grading it",
                'example' => [
                    'question_text' => 'Explain how deforestation contributes to climate change.',
                    'correct_answer' => 'A model answer covering carbon storage, released CO2 and lost absorption.',
                    'difficulty' => 'hard',
                ],
            ],
            'casestudy' => [
                'group'  => 'extended',
                'desc'   => 'case study: a short scenario followed by related sub-questions',
                'schema' => "- \"question_text\": the scenario or case description\n"
                          . "- NO \"options\" field\n"
                          . "- \"sub_questions\": array of 2 to 4 objects, each {\"question\": \"...\", \"answer\": \"...\"}",
                'example' => [
                    'question_text' => 'A village clinic sees a sharp rise in malaria cases after heavy flooding.',
                    'sub_questions' => [
                        ['question' => 'What is the most likely cause of the rise?', 'answer' => 'Standing water increased mosquito breeding sites.'],
                        ['question' => 'Recommend one control measure.', 'answer' => 'Drain standing water and distribute treated bed nets.'],
                    ],
                    'difficulty' => 'hard',
                ],
            ],
            'ordering' => [
                'group'  => 'extended',
                'desc'   => 'ordering question (arrange the items into the correct sequence)',
                'schema' => "- NO \"options\" field\n"
                          . "- \"items\": array of 3 to 6 strings in a SHUFFLED order\n"
                          . "- \"correct_answer\": the same strings as an array in the CORRECT order",
                'example' => [
                    'question_text' => 'Arrange the stages of mitosis in the correct order.',
                    'items' => ['Anaphase', 'Metaphase', 'Telophase', 'Prophase'],
                    'correct_answer' => ['Prophase', 'Metaphase', 'Anaphase', 'Telophase'],
                    'difficulty' => 'medium',
                ],
            ],
        ];
    }

    /** Concrete rubric - this is what makes difficulty actually change the output. */
    public static function difficulty_rubric() {
        return [
            'easy' => 'EASY: test direct recall of a single fact stated explicitly in the text. '
                    . 'The answer can be found by locating one sentence. Distractors are clearly wrong '
                    . 'to anyone who has read the passage.',
            'medium' => 'MEDIUM: test understanding rather than recall. The learner must paraphrase, '
                    . 'interpret, or apply a stated idea to a straightforward example. Distractors are '
                    . 'plausible and require having understood the material.',
            'hard' => 'HARD: test analysis, synthesis or evaluation. The question must require combining '
                    . 'at least two pieces of information from the text, drawing an inference that is not '
                    . 'stated word for word, or applying the idea to a NEW situation not given in the text. '
                    . 'Distractors must be near-misses that are only wrong on careful reasoning.',
        ];
    }

    public static function difficulties() {
        return [
            'mixed'  => get_string('diff_mixed', 'block_learnx_quizgen'),
            'easy'   => get_string('diff_easy', 'block_learnx_quizgen'),
            'medium' => get_string('diff_medium', 'block_learnx_quizgen'),
            'hard'   => get_string('diff_hard', 'block_learnx_quizgen'),
        ];
    }

    public static function grade_levels() {
        return [
            ''       => get_string('grade_none', 'block_learnx_quizgen'),
            'grade7' => get_string('grade_7', 'block_learnx_quizgen'),
            'grade8' => get_string('grade_8', 'block_learnx_quizgen'),
            'grade9' => get_string('grade_9', 'block_learnx_quizgen'),
            'grade10' => get_string('grade_10', 'block_learnx_quizgen'),
            'grade11' => get_string('grade_11', 'block_learnx_quizgen'),
            'grade12' => get_string('grade_12', 'block_learnx_quizgen'),
        ];
    }

    /** Vocabulary / reasoning guidance per grade level. */
    public static function grade_guidance($grade) {
        $map = [
            'grade7'  => 'Pitch this at Grade 7 (about 13 years old). Use simple, concrete language and short sentences.',
            'grade8'  => 'Pitch this at Grade 8 (about 14 years old). Use straightforward language and allow simple two-step reasoning.',
            'grade9'  => 'Pitch this at Grade 9 (about 15 years old). Use correct subject terms and allow multi-step reasoning.',
            'grade10' => 'Pitch this at Grade 10 (about 16 years old). Use correct subject terminology and expect solid reasoning.',
            'grade11' => 'Pitch this at Grade 11 (about 17 years old). Use precise subject terminology and expect analytical reasoning.',
            'grade12' => 'Pitch this at Grade 12 (about 18 years old, exam preparation). Use precise terminology and expect exam-standard analysis.',
        ];
        return isset($map[$grade]) ? $map[$grade] : '';
    }

    public static function is_valid_type($type) {
        $types = self::types();
        return isset($types[$type]);
    }

    /**
     * Plain English labels. These are the fallback used if the language strings
     * are not available for any reason, so the menu can never show a raw key.
     * They match the labels used in the LearnX question generator.
     */
    public static function fallback_labels() {
        return [
            'multichoice'   => 'Multiple choice (single answer)',
            'truefalse'     => 'True / false',
            'shortanswer'   => 'Short answer',
            'multiresponse' => 'Multiple response (select all that apply)',
            'matching'      => 'Matching',
            'fillinblank'   => 'Fill in the blank',
            'essay'         => 'Essay / extended response',
            'casestudy'     => 'Case study / scenario based',
            'ordering'      => 'Ordering / sequencing',
        ];
    }

    /** Group headings, with the same fallback treatment. */
    public static function group_label($group) {
        $fallbacks = [
            'basic'    => 'Basic Types',
            'advanced' => 'Advanced Types',
            'extended' => 'Extended Response',
        ];
        $key = 'group_' . $group;
        $label = get_string($key, 'block_learnx_quizgen');
        // get_string returns [[key]] when a string is missing.
        if (strpos($label, '[[') === 0) {
            return isset($fallbacks[$group]) ? $fallbacks[$group] : $group;
        }
        return $label;
    }

    public static function type_label($type) {
        $fallbacks = self::fallback_labels();
        $label = get_string('qt_' . $type, 'block_learnx_quizgen');
        // get_string returns [[key]] when a string is missing.
        if (strpos($label, '[[') === 0) {
            return isset($fallbacks[$type]) ? $fallbacks[$type] : $type;
        }
        return $label;
    }

    /** Maximum questions per run, from admin settings. */
    public static function max_questions() {
        $max = (int) get_config('block_learnx_quizgen', 'maxquestions');
        return $max > 0 ? $max : 50;
    }

    /** Questions requested per API call when batching a large run. */
    public static function batch_size() {
        $size = (int) get_config('block_learnx_quizgen', 'batchsize');
        return $size > 0 ? $size : 10;
    }
}


/**
 * OpenAI client. Builds the prompt, calls the API with Moodle's curl wrapper,
 * and normalises the response. Pure PHP - no external service involved.
 */
class block_learnx_quizgen_ai {

    /** @var string */
    private $apikey;
    /** @var string */
    private $apiurl;
    /** @var string */
    private $model;
    /** @var int */
    private $timeout;

    public function __construct() {
        $this->apikey  = (string) get_config('block_learnx_quizgen', 'apikey');
        $this->apiurl  = (string) get_config('block_learnx_quizgen', 'apiurl');
        $this->model   = (string) get_config('block_learnx_quizgen', 'model');
        $this->timeout = (int) get_config('block_learnx_quizgen', 'timeout');

        if (empty($this->apiurl)) {
            $this->apiurl = 'https://api.openai.com/v1/chat/completions';
        }
        if (empty($this->model)) {
            $this->model = 'gpt-4o-mini';
        }
        if ($this->timeout <= 0) {
            $this->timeout = 120;
        }
    }

    /** Is the plugin configured with an API key? */
    public function is_configured() {
        return trim($this->apikey) !== '';
    }

    /**
     * Generate questions, batching large requests into several API calls so that
     * any number of questions can be produced without hitting token limits.
     *
     * @param string $sourcetext
     * @param string $qtype
     * @param int $num
     * @param array $meta ['difficulty' => ..., 'grade_level' => ..., 'document_title' => ...]
     * @return array List of normalised question arrays.
     * @throws moodle_exception
     */
    public function generate_questions($sourcetext, $qtype, $num, array $meta = []) {
        if (!$this->is_configured()) {
            throw new moodle_exception('error_noapikey', 'block_learnx_quizgen');
        }
        if (!block_learnx_quizgen_config::is_valid_type($qtype)) {
            throw new moodle_exception('error_invalidtype', 'block_learnx_quizgen');
        }

        $len = core_text::strlen($sourcetext);
        if ($len < block_learnx_quizgen_config::MIN_SOURCE) {
            throw new moodle_exception('error_textshort', 'block_learnx_quizgen',
                '', block_learnx_quizgen_config::MIN_SOURCE);
        }
        if ($len > block_learnx_quizgen_config::MAX_SOURCE) {
            $sourcetext = core_text::substr($sourcetext, 0, block_learnx_quizgen_config::MAX_SOURCE);
        }

        $max = block_learnx_quizgen_config::max_questions();
        $num = max(1, min((int) $num, $max));

        $batchsize = block_learnx_quizgen_config::batch_size();
        $all = [];
        $remaining = $num;
        $batchindex = 0;

        while ($remaining > 0) {
            $want = min($batchsize, $remaining);
            $existing = $this->summarise_existing($all);

            $questions = $this->call_once($sourcetext, $qtype, $want, $meta, $existing, $batchindex);
            if (empty($questions)) {
                // Stop rather than loop forever if the model returns nothing.
                break;
            }
            foreach ($questions as $q) {
                $all[] = $q;
            }
            $remaining = $num - count($all);
            $batchindex++;

            // Safety valve against a model that keeps under-delivering.
            if ($batchindex > 20) {
                break;
            }
        }

        return array_slice($all, 0, $num);
    }

    /**
     * Short list of questions already produced, so later batches do not repeat
     * them. Kept brief to save tokens.
     */
    private function summarise_existing(array $all) {
        if (empty($all)) {
            return '';
        }
        $lines = [];
        foreach ($all as $q) {
            $lines[] = '- ' . core_text::substr($q['question_text'], 0, 90);
        }
        // Only the most recent 25, to keep the prompt small.
        $lines = array_slice($lines, -25);
        return implode("\n", $lines);
    }

    /**
     * One API call for one batch.
     *
     * @return array
     */
    private function call_once($sourcetext, $qtype, $num, array $meta, $existing, $batchindex) {
        $types = block_learnx_quizgen_config::types();
        $rule = $types[$qtype];

        $difficulty = !empty($meta['difficulty']) ? $meta['difficulty'] : 'mixed';
        $grade      = !empty($meta['grade_level']) ? $meta['grade_level'] : '';
        $doctitle   = !empty($meta['document_title']) ? $meta['document_title'] : '';

        $rubric = block_learnx_quizgen_config::difficulty_rubric();

        if ($difficulty === 'mixed') {
            $diffblock = "Difficulty: MIXED. Spread the questions across easy, medium and hard using "
                . "roughly equal numbers of each. For EACH question set its \"difficulty\" field to the "
                . "level you actually used.\n"
                . $rubric['easy'] . "\n" . $rubric['medium'] . "\n" . $rubric['hard'];
        } else {
            $level = isset($rubric[$difficulty]) ? $rubric[$difficulty] : $rubric['medium'];
            $diffblock = "Difficulty: " . core_text::strtoupper($difficulty) . " - EVERY question must be "
                . "at this level.\n" . $level . "\n"
                . "The difficulty must show in the thinking each question demands. Do not simply reword "
                . "the same facts and relabel them.";
        }

        $gradeblock = block_learnx_quizgen_config::grade_guidance($grade);
        if ($doctitle !== '') {
            $gradeblock .= ($gradeblock !== '' ? "\n" : '') . 'The material is titled: ' . $doctitle . '.';
        }

        $examplejson = json_encode(['questions' => [$rule['example']]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $avoid = '';
        if ($existing !== '') {
            $avoid = "\n\nThese questions have already been written. Do NOT repeat them or ask the same "
                   . "thing in different words. Cover different parts of the text:\n" . $existing;
        }

        $system = "You are a strict quiz generator for a secondary school. Follow these rules EXACTLY, "
            . "with no exceptions.\n\n"
            . "Task: write exactly {$num} {$rule['desc']} questions based ONLY on the text supplied by the user.\n\n"
            . $diffblock . "\n\n"
            . ($gradeblock !== '' ? $gradeblock . "\n\n" : '')
            . "Output rules:\n"
            . "- Return ONLY a valid JSON object with a single key \"questions\".\n"
            . "- \"questions\" must be an array of exactly {$num} objects.\n"
            . "- Each object MUST include:\n"
            . "  - \"question_text\": a clear question string\n"
            . "  - \"difficulty\": one of \"easy\", \"medium\", \"hard\" (the level of THIS question)\n"
            . $rule['schema'] . "\n"
            . "- Do NOT add any fields other than those listed above.\n"
            . "- Do NOT use markdown, code fences, explanations or any text outside the JSON.\n"
            . "- Every question must be answerable from the supplied text alone.\n\n"
            . "Example of the required shape for type \"{$qtype}\":\n" . $examplejson;

        $user = "Text:\n----------------------------------------\n"
            . $sourcetext
            . "\n----------------------------------------"
            . $avoid
            . "\n\nWrite exactly {$num} {$qtype} questions now, honouring the difficulty rules above.";

        $payload = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $user],
            ],
            'temperature' => 0.6,
            'response_format' => ['type' => 'json_object'],
        ];

        $raw = $this->post($payload);
        return $this->parse_response($raw, $qtype, $difficulty, $num);
    }

    /**
     * POST to the API and return the assistant message content.
     *
     * @return string
     * @throws moodle_exception
     */
    private function post(array $payload) {
        $curl = new \curl();
        $curl->setHeader([
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apikey,
        ]);

        $options = [
            'CURLOPT_TIMEOUT'        => $this->timeout,
            'CURLOPT_CONNECTTIMEOUT' => 20,
            'CURLOPT_RETURNTRANSFER' => true,
        ];

        $response = $curl->post($this->apiurl, json_encode($payload), $options);
        $info = $curl->get_info();
        $errno = $curl->get_errno();

        if ($errno || $response === false) {
            throw new moodle_exception('error_connection', 'block_learnx_quizgen', '', $curl->error);
        }

        $code = isset($info['http_code']) ? (int) $info['http_code'] : 0;
        $decoded = json_decode($response, true);

        if ($code !== 200) {
            $message = 'HTTP ' . $code;
            if (isset($decoded['error']['message'])) {
                $message .= ': ' . $decoded['error']['message'];
            }
            throw new moodle_exception('error_api', 'block_learnx_quizgen', '', $message);
        }

        if (!is_array($decoded) || !isset($decoded['choices'][0]['message']['content'])) {
            throw new moodle_exception('error_badresponse', 'block_learnx_quizgen');
        }

        return (string) $decoded['choices'][0]['message']['content'];
    }

    /**
     * Decode the model's JSON and normalise every question.
     *
     * @return array
     */
    private function parse_response($raw, $qtype, $requesteddifficulty, $num) {
        $raw = trim($raw);
        // Strip code fences if the model added them despite instructions.
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw);

        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['questions']) || !is_array($data['questions'])) {
            throw new moodle_exception('error_badjson', 'block_learnx_quizgen');
        }

        $out = [];
        foreach (array_slice($data['questions'], 0, $num) as $q) {
            if (!is_array($q) || trim((string) ($q['question_text'] ?? '')) === '') {
                continue;
            }
            $item = self::normalise($q, $qtype, $requesteddifficulty);

            // Discard structurally useless results rather than importing junk.
            if ($qtype === 'matching' && count($item['pairs']) < 2) {
                continue;
            }
            if ($qtype === 'ordering' && count($item['items']) < 2) {
                continue;
            }
            if (in_array($qtype, ['multichoice', 'multiresponse'], true) && count($item['options']) < 2) {
                continue;
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Force one model-produced question into the exact shape the rest of the
     * plugin expects, always stamping question_type and difficulty.
     *
     * @return array
     */
    public static function normalise(array $q, $qtype, $requesteddifficulty) {
        // Honour the model's per-question level only when "mixed" was asked for.
        if ($requesteddifficulty === 'mixed') {
            $d = core_text::strtolower(trim((string) ($q['difficulty'] ?? '')));
            $difficulty = in_array($d, ['easy', 'medium', 'hard'], true) ? $d : 'medium';
        } else {
            $difficulty = $requesteddifficulty;
        }

        $item = [
            'question_text' => trim((string) $q['question_text']),
            'question_type' => $qtype,
            'difficulty'    => $difficulty,
            'options'       => [],
            'pairs'         => [],
            'items'         => [],
            'sub_questions' => [],
            'correct_answer' => '',
        ];

        switch ($qtype) {
            case 'multichoice':
                $item['options'] = self::string_list($q['options'] ?? []);
                $item['correct_answer'] = trim((string) ($q['correct_answer'] ?? ''));
                break;

            case 'multiresponse':
                $item['options'] = self::string_list($q['options'] ?? []);
                $ca = $q['correct_answer'] ?? [];
                $item['correct_answer'] = is_array($ca) ? self::string_list($ca) : [trim((string) $ca)];
                break;

            case 'truefalse':
                $ca = $q['correct_answer'] ?? 'true';
                if (is_bool($ca)) {
                    $ca = $ca ? 'true' : 'false';
                }
                $item['correct_answer'] = core_text::strtolower(trim((string) $ca));
                break;

            case 'shortanswer':
            case 'fillinblank':
                $item['correct_answer'] = trim((string) ($q['correct_answer'] ?? ''));
                if (!empty($q['acceptable_answers']) && is_array($q['acceptable_answers'])) {
                    $item['acceptable_answers'] = self::string_list($q['acceptable_answers']);
                }
                break;

            case 'essay':
                $item['correct_answer'] = trim((string) ($q['correct_answer'] ?? ''));
                break;

            case 'matching':
                $pairs = [];
                if (!empty($q['pairs']) && is_array($q['pairs'])) {
                    foreach ($q['pairs'] as $p) {
                        if (!is_array($p)) {
                            continue;
                        }
                        $left  = trim((string) ($p['left'] ?? ''));
                        $right = trim((string) ($p['right'] ?? ''));
                        if ($left !== '' && $right !== '') {
                            $pairs[] = ['left' => $left, 'right' => $right];
                        }
                    }
                }
                $item['pairs'] = $pairs;
                break;

            case 'casestudy':
                $subs = [];
                if (!empty($q['sub_questions']) && is_array($q['sub_questions'])) {
                    foreach ($q['sub_questions'] as $s) {
                        if (!is_array($s)) {
                            continue;
                        }
                        $sq = trim((string) ($s['question'] ?? ''));
                        $sa = trim((string) ($s['answer'] ?? ''));
                        if ($sq !== '') {
                            $subs[] = ['question' => $sq, 'answer' => $sa];
                        }
                    }
                }
                $item['sub_questions'] = $subs;
                break;

            case 'ordering':
                $item['items'] = self::string_list($q['items'] ?? []);
                $ca = $q['correct_answer'] ?? [];
                $item['correct_answer'] = is_array($ca) ? self::string_list($ca) : [];
                break;
        }

        return $item;
    }

    /** Cast a mixed array into a clean list of trimmed strings. */
    private static function string_list($value) {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $v) {
            if (is_scalar($v)) {
                $s = trim((string) $v);
                if ($s !== '') {
                    $out[] = $s;
                }
            }
        }
        return $out;
    }
}


/**
 * Text extraction from uploaded documents. Pure PHP with graceful fallbacks.
 */
class block_learnx_quizgen_document {

    /** Maximum upload size in bytes (10 MB). */
    const MAX_BYTES = 10485760;

    /**
     * @param string $filepath Temporary path of the uploaded file.
     * @param string $filename Original filename (used for the extension).
     * @return string Extracted text.
     * @throws moodle_exception
     */
    public static function extract($filepath, $filename) {
        $ext = core_text::strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        switch ($ext) {
            case 'txt':
                return self::from_text($filepath);
            case 'docx':
                return self::from_docx($filepath);
            case 'pdf':
                return self::from_pdf($filepath);
            default:
                throw new moodle_exception('error_badformat', 'block_learnx_quizgen', '', $ext);
        }
    }

    private static function from_text($filepath) {
        $text = file_get_contents($filepath);
        if ($text === false) {
            throw new moodle_exception('error_readfile', 'block_learnx_quizgen');
        }
        return $text;
    }

    /** DOCX is a ZIP; read word/document.xml and strip the tags. */
    private static function from_docx($filepath) {
        if (!class_exists('ZipArchive')) {
            throw new moodle_exception('error_nozip', 'block_learnx_quizgen');
        }
        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            throw new moodle_exception('error_baddocx', 'block_learnx_quizgen');
        }
        $xmlstr = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xmlstr === false) {
            throw new moodle_exception('error_baddocx', 'block_learnx_quizgen');
        }

        // Turn paragraph and break tags into newlines before stripping the rest.
        $xmlstr = str_replace(['</w:p>', '<w:br/>', '<w:tab/>'], ["\n", "\n", ' '], $xmlstr);
        $text = strip_tags($xmlstr);
        return html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * PDF: try the pdftotext utility, then the smalot/pdfparser library if the
     * site happens to have it. Neither is required by this plugin.
     */
    /**
     * Does this string contain real readable text, as opposed to only whitespace
     * or page-separator control characters? pdftotext emits a form feed per page
     * even for a scanned PDF with no text, so a plain trim() is not enough to
     * decide that extraction succeeded.
     *
     * @param string $text
     * @return bool
     */
    private static function has_text($text) {
        $alnum = preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $text);
        if ($alnum === null) {
            // Non-UTF-8 subject; fall back to an ASCII check.
            $alnum = preg_replace('/[^A-Za-z0-9]+/', '', (string) $text);
        }
        return core_text::strlen((string) $alnum) >= 3;
    }

    private static function from_pdf($filepath) {
        // 1. Preferred: the pdftotext binary, if the server happens to have it.
        //    It gives the best layout fidelity.
        $which = @shell_exec('which pdftotext 2>/dev/null');
        if (!empty($which)) {
            $out = $filepath . '.txt';
            @shell_exec('pdftotext -layout ' . escapeshellarg($filepath) . ' ' . escapeshellarg($out) . ' 2>/dev/null');
            if (file_exists($out)) {
                $text = file_get_contents($out);
                @unlink($out);
                if (self::has_text($text)) {
                    return $text;
                }
            }
        }

        // 2. The smalot/pdfparser library, if the site has it installed.
        if (class_exists('\\Smalot\\PdfParser\\Parser')) {
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($filepath);
                $text = $pdf->getText();
                if (self::has_text($text)) {
                    return $text;
                }
            } catch (\Throwable $e) {
                $e = null; // Fall through to the built in parser.
            }
        }

        // 3. Built in pure PHP parser. Needs nothing installed on the server,
        //    so text based PDFs work even where poppler-utils is unavailable.
        $text = self::pdf_text_php($filepath);
        if (self::has_text($text)) {
            return $text;
        }

        // 4. OCR fallback. Reaching here means the PDF has no text layer - it is
        //    a scanned or image only document. If OCR is enabled and the tools
        //    are present, rasterise the pages and read them with OCR.
        if (get_config('block_learnx_quizgen', 'enableocr')) {
            $text = self::ocr_pdf($filepath);
            if (self::has_text($text)) {
                return $text;
            }
        }

        // Nothing worked: a scanned PDF with OCR unavailable or unreadable.
        throw new moodle_exception('error_nopdf', 'block_learnx_quizgen');
    }

    /**
     * Read a scanned / image only PDF with OCR.
     *
     * Rasterises each page to a PNG with pdftoppm, then runs tesseract on each
     * page image. Both are external tools; if either is missing this returns an
     * empty string and the caller reports that the PDF could not be read.
     *
     * OCR is slow, so the number of pages is capped by the ocrmaxpages setting.
     *
     * @param string $filepath
     * @return string
     */
    private static function ocr_pdf($filepath) {
        $tesseract = trim((string) get_config('block_learnx_quizgen', 'pathtotesseract'));
        $pdftoppm  = trim((string) get_config('block_learnx_quizgen', 'pathtopdftoppm'));
        if ($tesseract === '') {
            $tesseract = trim((string) @shell_exec('which tesseract 2>/dev/null'));
        }
        if ($pdftoppm === '') {
            $pdftoppm = trim((string) @shell_exec('which pdftoppm 2>/dev/null'));
        }
        if ($tesseract === '' || $pdftoppm === '' || !is_executable($tesseract) || !is_executable($pdftoppm)) {
            // Tools not available on this server.
            return '';
        }

        $lang    = trim((string) get_config('block_learnx_quizgen', 'ocrlanguage'));
        $maxpages = (int) get_config('block_learnx_quizgen', 'ocrmaxpages');
        $dpi     = (int) get_config('block_learnx_quizgen', 'ocrdpi');
        if ($lang === '') {
            $lang = 'eng';
        }
        if ($maxpages <= 0) {
            $maxpages = 30;
        }
        if ($dpi <= 0) {
            $dpi = 200;
        }
        // Guard the language string: letters, digits, underscore and + only.
        if (!preg_match('/^[A-Za-z0-9_+]+$/', $lang)) {
            $lang = 'eng';
        }

        // OCR can be slow; give it room if the environment allows.
        if (class_exists('core_php_time_limit')) {
            \core_php_time_limit::raise(300);
        }

        $workdir = make_request_directory();
        $prefix  = $workdir . '/page';

        // Rasterise up to $maxpages pages to PNG.
        $cmd = escapeshellarg($pdftoppm)
             . ' -png -r ' . (int) $dpi
             . ' -f 1 -l ' . (int) $maxpages . ' '
             . escapeshellarg($filepath) . ' ' . escapeshellarg($prefix)
             . ' 2>/dev/null';
        @shell_exec($cmd);

        $images = glob($workdir . '/page*.png');
        if (empty($images)) {
            return '';
        }
        sort($images);

        $text = '';
        foreach ($images as $image) {
            // tesseract <image> stdout -l <lang>
            $out = @shell_exec(
                escapeshellarg($tesseract) . ' ' . escapeshellarg($image)
                . ' stdout -l ' . escapeshellarg($lang) . ' 2>/dev/null'
            );
            if (is_string($out) && trim($out) !== '') {
                $text .= $out . "\n";
            }
            @unlink($image);
        }

        return trim($text);
    }

    /**
     * Extract text from a PDF using only PHP.
     *
     * Walks every stream object, undoes the ASCII85 and Flate filters, and reads
     * the Tj / TJ text showing operators out of the content streams. This covers
     * the great majority of text based PDFs. It cannot read scanned documents,
     * which contain images rather than text.
     *
     * @param string $filepath
     * @return string
     */
    public static function pdf_text_php($filepath) {
        $data = @file_get_contents($filepath);
        if ($data === false || $data === '') {
            return '';
        }

        $text = '';
        $offset = 0;
        $guard = 0;

        while (($start = strpos($data, 'stream', $offset)) !== false) {
            if (++$guard > 5000) {
                break; // Pathological file - stop rather than spin.
            }
            $end = strpos($data, 'endstream', $start);
            if ($end === false) {
                break;
            }

            // Step over the end of line that follows the "stream" keyword.
            $s = $start + 6;
            if (substr($data, $s, 2) === "\r\n") {
                $s += 2;
            } else if (isset($data[$s]) && ($data[$s] === "\n" || $data[$s] === "\r")) {
                $s += 1;
            }

            $raw = substr($data, $s, $end - $s);
            $offset = $end + 9;

            $content = self::pdf_decode_stream($raw);
            if ($content === '') {
                continue;
            }
            $page = self::pdf_stream_text($content);
            if ($page !== '') {
                $text .= $page . "\n";
            }
        }

        return trim($text);
    }

    /**
     * Undo the stream filters. Tries ASCII85 and the various zlib wrappings
     * until something that looks like a content stream comes out.
     *
     * @param string $raw
     * @return string Decoded content, or '' if this is not a text stream.
     */
    private static function pdf_decode_stream($raw) {
        $candidates = [$raw];
        $ascii = self::pdf_ascii85_decode($raw);
        if ($ascii !== '') {
            $candidates[] = $ascii;
        }

        foreach ($candidates as $candidate) {
            foreach ([1, 2, 3] as $mode) {
                if ($mode === 1) {
                    $result = @gzuncompress($candidate);
                } else if ($mode === 2) {
                    $result = @gzinflate($candidate);
                } else {
                    $result = @gzinflate(substr($candidate, 2));
                }
                if (is_string($result) && $result !== '' && self::pdf_looks_like_text($result)) {
                    return $result;
                }
            }
            // Some PDFs store the content stream uncompressed.
            if (self::pdf_looks_like_text($candidate)) {
                return $candidate;
            }
        }

        return '';
    }

    /** Does this decoded stream contain text showing operators? */
    private static function pdf_looks_like_text($content) {
        return (strpos($content, 'Tj') !== false || strpos($content, 'TJ') !== false);
    }

    /**
     * Decode an ASCII85 (base 85) encoded stream.
     *
     * @param string $str
     * @return string
     */
    private static function pdf_ascii85_decode($str) {
        $str = preg_replace('/\s+/', '', $str);
        if ($str === null || $str === '') {
            return '';
        }
        if (substr($str, 0, 2) === '<~') {
            $str = substr($str, 2);
        }
        $terminator = strpos($str, '~>');
        if ($terminator !== false) {
            $str = substr($str, 0, $terminator);
        }

        $out = '';
        $chunk = [];
        $length = strlen($str);

        for ($i = 0; $i < $length; $i++) {
            $char = $str[$i];
            if ($char === 'z' && empty($chunk)) {
                $out .= "\0\0\0\0";
                continue;
            }
            $value = ord($char) - 33;
            if ($value < 0 || $value > 84) {
                continue;
            }
            $chunk[] = $value;
            if (count($chunk) === 5) {
                $number = 0;
                foreach ($chunk as $digit) {
                    $number = $number * 85 + $digit;
                }
                $out .= pack('N', $number);
                $chunk = [];
            }
        }

        // Flush a partial group.
        $count = count($chunk);
        if ($count > 1) {
            for ($i = $count; $i < 5; $i++) {
                $chunk[] = 84;
            }
            $number = 0;
            foreach ($chunk as $digit) {
                $number = $number * 85 + $digit;
            }
            $out .= substr(pack('N', $number), 0, $count - 1);
        }

        return $out;
    }

    /**
     * Read the visible strings out of one decoded content stream.
     *
     * @param string $content
     * @return string
     */
    private static function pdf_stream_text($content) {
        $out = '';

        // Matches either  [(a) -250 (b)] TJ   or   (text) Tj
        $pattern = '/\[((?:[^\[\]\\\\]|\\\\.)*)\]\s*TJ'
                 . '|\(((?:[^()\\\\]|\\\\.)*)\)\s*(?:Tj|\')/s';

        if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                if (isset($match[1]) && $match[1] !== '') {
                    // A TJ array: join every bracketed piece inside it.
                    if (preg_match_all('/\(((?:[^()\\\\]|\\\\.)*)\)/s', $match[1], $parts)) {
                        foreach ($parts[1] as $part) {
                            $out .= self::pdf_unescape($part);
                        }
                    }
                    $out .= ' ';
                } else if (isset($match[2])) {
                    $out .= self::pdf_unescape($match[2]) . ' ';
                }
            }
        }

        $out = preg_replace('/[ ]{2,}/', ' ', $out);
        return trim((string) $out);
    }

    /** Resolve PDF string escapes, including octal codes. */
    private static function pdf_unescape($str) {
        $str = strtr($str, [
            '\\n' => "\n", '\\r' => "\r", '\\t' => "\t",
            '\\b' => '', '\\f' => '',
            '\\(' => '(', '\\)' => ')', '\\\\' => '\\',
        ]);
        $str = preg_replace_callback('/\\\\([0-7]{1,3})/', function ($m) {
            return chr(octdec($m[1]));
        }, $str);
        return (string) $str;
    }

    /**
     * Clean and normalise extracted or pasted text.
     *
     * Important: preg_replace() with the /u modifier returns NULL if the subject
     * is not valid UTF-8, or if the PCRE backtrack limit is hit. A single stray
     * byte - a Word smart quote or an en dash pasted from Office - would then
     * silently wipe the whole document. Everything below exists to make sure the
     * text survives no matter what is thrown at it.
     */
    public static function normalise($text) {
        $text = (string) $text;
        if (trim($text) === '') {
            return '';
        }

        // 1. Repair the encoding before any unicode regex touches the text.
        $text = self::force_utf8($text);

        // 2. Give PCRE enough headroom for a long document.
        $needed = max(1000000, strlen($text) * 8);
        if ((int) ini_get('pcre.backtrack_limit') < $needed) {
            @ini_set('pcre.backtrack_limit', (string) $needed);
        }
        if ((int) ini_get('pcre.recursion_limit') < 100000) {
            @ini_set('pcre.recursion_limit', '100000');
        }

        // 3. Clean up, never destroying the text if a pattern fails.
        $text = self::safe_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text);
        $text = self::safe_replace('/[ \t]+/u', ' ', $text);
        $text = self::safe_replace('/\n{3,}/u', "\n\n", $text);

        return trim($text);
    }

    /**
     * Coerce a string into valid UTF-8, discarding only the bytes that cannot be
     * represented. Office documents frequently contain Windows-1252 characters
     * (curly quotes, en dashes) that are not valid UTF-8 on their own.
     *
     * @param string $text
     * @return string
     */
    public static function force_utf8($text) {
        $text = str_replace("\0", '', (string) $text);

        if (function_exists('mb_check_encoding') && mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        // Moodle's own repair function first.
        if (function_exists('fix_utf8')) {
            $fixed = fix_utf8($text);
            if (is_string($fixed) && $fixed !== ''
                    && (!function_exists('mb_check_encoding') || mb_check_encoding($fixed, 'UTF-8'))) {
                return $fixed;
            }
        }

        // Windows-1252 is the usual culprit for text out of Word.
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'UTF-8, Windows-1252, ISO-8859-1');
            if (is_string($converted) && $converted !== ''
                    && mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }

        // Last resort: drop the offending bytes.
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }

        return $text;
    }

    /**
     * preg_replace() that can never destroy the subject. If the pattern fails
     * (invalid UTF-8, backtrack limit) the original text is returned untouched
     * rather than NULL.
     *
     * @param string $pattern
     * @param string $replacement
     * @param string $subject
     * @return string
     */
    private static function safe_replace($pattern, $replacement, $subject) {
        $result = preg_replace($pattern, $replacement, $subject);
        if ($result !== null) {
            return $result;
        }
        // Retry without the unicode modifier.
        $ascii = preg_replace(preg_replace('/u$/', '', $pattern), $replacement, $subject);
        return ($ascii === null) ? $subject : $ascii;
    }
}


/**
 * Converts generated questions into Moodle XML and imports them into the
 * question bank using core's own importer, so that Moodle builds the
 * question_bank_entries / question_versions / question records correctly.
 */
class block_learnx_quizgen_qbank {

    /**
     * Import every supplied question into the course question bank.
     *
     * @param array $questions
     * @param stdClass $course
     * @param context $coursecontext
     * @return array ['count' => int, 'skipped' => int, 'category' => stdClass]
     * @throws moodle_exception
     */
    public static function import(array $questions, $course, $coursecontext) {
        global $CFG, $DB;

        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/editlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');

        list($xml, $converted, $skipped) = self::build_xml($questions);
        if ($converted === 0) {
            throw new moodle_exception('error_nothingconverted', 'block_learnx_quizgen');
        }

        // On Moodle 5.0+ question categories must live in a question bank module
        // context (mod_qbank), not the course context. Resolve the right one.
        $qcontext = self::resolve_context($course, $coursecontext);

        $catname = get_string('qbank_categoryname', 'block_learnx_quizgen');
        $fallback = question_get_default_category($qcontext->id, true);
        $category = self::get_or_create_category($qcontext, $catname, $fallback);

        $tmpdir = make_request_directory();
        $tmpfile = $tmpdir . '/learnx_quizgen_import.xml';
        file_put_contents($tmpfile, $xml);

        $contexts = new \core_question\local\bank\question_edit_contexts($qcontext);

        $qformat = new qformat_xml();
        $qformat->setContexts($contexts->all());
        $qformat->setCourse($course);
        $qformat->setCategory($category);
        $qformat->setFilename($tmpfile);
        $qformat->setRealfilename('learnx_quizgen_import.xml');
        $qformat->setMatchgrades('nearest');
        $qformat->setCatfromfile(false);
        $qformat->setContextfromfile(false);
        $qformat->setStoponerror(true);

        // The name of this setter varies between Moodle versions.
        if (method_exists($qformat, 'setDisplayprogress')) {
            $qformat->setDisplayprogress(false);
        } else if (method_exists($qformat, 'set_display_progress')) {
            $qformat->set_display_progress(false);
        }

        // Run the import, swallowing the importer's own output.
        ob_start();
        try {
            $ok = $qformat->importpreprocess()
                && $qformat->importprocess()
                && $qformat->importpostprocess();
            $output = ob_get_clean();
        } catch (\Throwable $e) {
            $output = ob_get_clean();
            if ($DB->is_transaction_started()) {
                try {
                    $DB->force_transaction_rollback();
                } catch (\Throwable $ignore) {
                    $ignore = null;
                }
            }
            $detail = $e->getMessage();
            if (!empty($e->debuginfo)) {
                $detail .= ' ' . $e->debuginfo;
            }
            throw new moodle_exception('error_importfailed', 'block_learnx_quizgen', '', $detail);
        }

        if (!$ok) {
            throw new moodle_exception('error_importfailed', 'block_learnx_quizgen', '',
                strip_tags((string) $output));
        }

        $count = (isset($qformat->questionids) && is_array($qformat->questionids))
            ? count($qformat->questionids)
            : $converted;

        return ['count' => $count, 'skipped' => $skipped, 'category' => $category];
    }

    /**
     * The context question categories must live in: the course's default
     * question bank module on Moodle 5.0+, else the course context.
     *
     * @return context
     */
    public static function resolve_context($course, $coursecontext) {
        $helper = '\core_question\local\bank\question_bank_helper';
        if (class_exists($helper) && method_exists($helper, 'get_default_open_instance_system_type')) {
            try {
                $qbank = $helper::get_default_open_instance_system_type($course, true);
                if (!empty($qbank->context->id)) {
                    return $qbank->context;
                }
            } catch (\Throwable $e) {
                // Fall through to the course context.
            }
        }
        return $coursecontext;
    }

    /** Find our named category in the context, or create it under "top". */
    private static function get_or_create_category($context, $catname, $fallback) {
        global $DB;

        try {
            $existing = $DB->get_record('question_categories', [
                'contextid' => $context->id,
                'name'      => $catname,
            ]);
            if ($existing) {
                return $existing;
            }

            $top = question_get_top_category($context->id, true);

            $cat = new stdClass();
            $cat->parent     = $top ? $top->id : 0;
            $cat->contextid  = $context->id;
            $cat->name       = $catname;
            $cat->info       = get_string('qbank_categoryinfo', 'block_learnx_quizgen');
            $cat->infoformat = FORMAT_HTML;
            $cat->stamp      = make_unique_id_code();
            $cat->sortorder  = 999;
            $cat->id = $DB->insert_record('question_categories', $cat);
            return $cat;

        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Build a Moodle XML document from the questions.
     *
     * @return array [string $xml, int $converted, int $skipped]
     */
    public static function build_xml(array $questions) {
        $body = '';
        $converted = 0;
        $skipped = 0;
        $n = 0;

        foreach ($questions as $q) {
            $n++;
            $chunk = self::question_to_xml($q, $n);
            if ($chunk === '') {
                $skipped++;
                continue;
            }
            $body .= $chunk;
            $converted++;
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<quiz>' . "\n" . $body . '</quiz>' . "\n";
        return [$xml, $converted, $skipped];
    }

    /** One question -> one <question> element (or '' if unusable). */
    private static function question_to_xml($q, $n) {
        $type = !empty($q['question_type']) ? $q['question_type'] : 'essay';
        $text = trim((string) ($q['question_text'] ?? ''));
        if ($text === '') {
            return '';
        }

        $name = get_string('qbank_questionprefix', 'block_learnx_quizgen') . ' ' . $n . ': '
              . core_text::substr(strip_tags($text), 0, 60);

        switch ($type) {
            case 'multichoice':
                return self::xml_multichoice($q, $name, $text, true);
            case 'multiresponse':
                return self::xml_multichoice($q, $name, $text, false);
            case 'truefalse':
                return self::xml_truefalse($q, $name, $text);
            case 'shortanswer':
            case 'fillinblank':
                return self::xml_shortanswer($q, $name, $text);
            case 'matching':
                return self::xml_matching($q, $name, $text);
            case 'casestudy':
                return self::xml_casestudy($q, $name, $text);
            case 'ordering':
                return self::xml_ordering($q, $name, $text);
            case 'essay':
            default:
                return self::xml_essay($q, $name, $text, null);
        }
    }

    private static function xml_multichoice($q, $name, $text, $single) {
        $options = !empty($q['options']) ? array_values($q['options']) : [];
        if (count($options) < 2) {
            return self::xml_shortanswer($q, $name, $text);
        }
        $options = self::strip_prefixes($options);

        $correct = self::resolve_correct($options, $q['correct_answer'] ?? []);
        if (empty($correct)) {
            $correct = [0];
        }
        if ($single) {
            $correct = [$correct[0]];
        }
        $set = array_flip($correct);
        $numcorrect = max(1, count($set));

        $answers = '';
        foreach ($options as $i => $opt) {
            $iscorrect = isset($set[$i]);
            if ($single) {
                $fraction = $iscorrect ? '100' : '0';
            } else {
                $fraction = $iscorrect ? (string) round(100 / $numcorrect, 5) : '0';
            }
            $answers .= '    <answer fraction="' . $fraction . '" format="html"><text>'
                . self::cdata($opt) . '</text>'
                . '<feedback format="html"><text></text></feedback></answer>' . "\n";
        }

        $xml  = '  <question type="multichoice">' . "\n";
        $xml .= self::xml_head($name, $text);
        $xml .= '    <defaultgrade>1.0000000</defaultgrade>' . "\n";
        $xml .= '    <penalty>0.3333333</penalty>' . "\n";
        $xml .= '    <single>' . ($single ? 'true' : 'false') . '</single>' . "\n";
        $xml .= '    <shuffleanswers>true</shuffleanswers>' . "\n";
        $xml .= '    <answernumbering>abc</answernumbering>' . "\n";
        $xml .= $answers;
        $xml .= '  </question>' . "\n";
        return $xml;
    }

    private static function xml_truefalse($q, $name, $text) {
        $ca = $q['correct_answer'] ?? 'true';
        if (is_array($ca)) {
            $ca = reset($ca);
        }
        $istrue = in_array(self::norm($ca), ['true', 't', '1', 'yes'], true);

        $xml  = '  <question type="truefalse">' . "\n";
        $xml .= self::xml_head($name, $text);
        $xml .= '    <defaultgrade>1.0000000</defaultgrade>' . "\n";
        $xml .= '    <penalty>1.0000000</penalty>' . "\n";
        $xml .= '    <answer fraction="' . ($istrue ? '100' : '0') . '" format="moodle_auto_format">'
              . '<text>true</text><feedback format="html"><text></text></feedback></answer>' . "\n";
        $xml .= '    <answer fraction="' . ($istrue ? '0' : '100') . '" format="moodle_auto_format">'
              . '<text>false</text><feedback format="html"><text></text></feedback></answer>' . "\n";
        $xml .= '  </question>' . "\n";
        return $xml;
    }

    private static function xml_shortanswer($q, $name, $text) {
        $answers = [];
        $ca = $q['correct_answer'] ?? '';
        foreach ((is_array($ca) ? $ca : [$ca]) as $a) {
            if (trim((string) $a) !== '') {
                $answers[] = (string) $a;
            }
        }
        if (!empty($q['acceptable_answers']) && is_array($q['acceptable_answers'])) {
            foreach ($q['acceptable_answers'] as $a) {
                if (trim((string) $a) !== '') {
                    $answers[] = (string) $a;
                }
            }
        }
        $answers = array_values(array_unique($answers));
        if (empty($answers)) {
            return self::xml_essay($q, $name, $text, null);
        }

        $answerxml = '';
        foreach ($answers as $a) {
            $answerxml .= '    <answer fraction="100" format="moodle_auto_format"><text>'
                . self::cdata($a) . '</text>'
                . '<feedback format="html"><text></text></feedback></answer>' . "\n";
        }

        $xml  = '  <question type="shortanswer">' . "\n";
        $xml .= self::xml_head($name, $text);
        $xml .= '    <defaultgrade>1.0000000</defaultgrade>' . "\n";
        $xml .= '    <penalty>0.3333333</penalty>' . "\n";
        $xml .= '    <usecase>0</usecase>' . "\n";
        $xml .= $answerxml;
        $xml .= '  </question>' . "\n";
        return $xml;
    }

    private static function xml_matching($q, $name, $text) {
        $sub = '';
        $valid = 0;
        foreach (($q['pairs'] ?? []) as $pair) {
            $left  = trim((string) ($pair['left'] ?? ''));
            $right = trim((string) ($pair['right'] ?? ''));
            if ($left === '' || $right === '') {
                continue;
            }
            $sub .= '    <subquestion format="html"><text>' . self::cdata($left) . '</text>'
                  . '<answer><text>' . self::cdata($right) . '</text></answer></subquestion>' . "\n";
            $valid++;
        }
        // Moodle's matching type needs at least two complete pairs.
        if ($valid < 2) {
            return self::xml_essay($q, $name, $text, null);
        }

        $xml  = '  <question type="matching">' . "\n";
        $xml .= self::xml_head($name, $text);
        $xml .= '    <defaultgrade>1.0000000</defaultgrade>' . "\n";
        $xml .= '    <penalty>0.3333333</penalty>' . "\n";
        $xml .= '    <shuffleanswers>true</shuffleanswers>' . "\n";
        $xml .= $sub;
        $xml .= '  </question>' . "\n";
        return $xml;
    }

    private static function xml_casestudy($q, $name, $text) {
        $prompt = $text;
        $grader = [];
        $i = 1;
        foreach (($q['sub_questions'] ?? []) as $sq) {
            $question = trim((string) ($sq['question'] ?? ''));
            $answer   = trim((string) ($sq['answer'] ?? ''));
            if ($question === '') {
                continue;
            }
            $prompt .= "\n" . $i . '. ' . $question;
            if ($answer !== '') {
                $grader[] = $i . '. ' . $answer;
            }
            $i++;
        }
        return self::xml_essay($q, $name, $prompt, implode("\n", $grader));
    }

    /**
     * Ordering: use the contributed qtype_ordering when the site has it,
     * otherwise fall back to an essay listing the items.
     */
    private static function xml_ordering($q, $name, $text) {
        $items = $q['items'] ?? [];
        $correct = $q['correct_answer'] ?? [];
        if (!is_array($correct) || count($correct) < 2) {
            $correct = $items;
        }

        if (self::qtype_installed('ordering') && count($correct) >= 2) {
            $xml  = '  <question type="ordering">' . "\n";
            $xml .= self::xml_head($name, $text);
            $xml .= '    <defaultgrade>1.0000000</defaultgrade>' . "\n";
            $xml .= '    <penalty>0.3333333</penalty>' . "\n";
            $xml .= '    <selecttype>0</selecttype>' . "\n";
            $xml .= '    <selectcount>0</selectcount>' . "\n";
            $xml .= '    <gradingtype>1</gradingtype>' . "\n";
            $xml .= '    <showgrading>1</showgrading>' . "\n";
            // In qtype_ordering the answers are listed in the CORRECT order.
            foreach ($correct as $item) {
                $xml .= '    <answer fraction="0" format="html"><text>' . self::cdata($item) . '</text>'
                      . '<feedback format="html"><text></text></feedback></answer>' . "\n";
            }
            $xml .= '  </question>' . "\n";
            return $xml;
        }

        // Fallback: essay listing the shuffled items, correct order for the grader.
        $prompt = $text;
        if (!empty($items)) {
            $prompt .= "\n\n" . get_string('qbank_orderingprompt', 'block_learnx_quizgen') . "\n";
            foreach ($items as $item) {
                $prompt .= '- ' . $item . "\n";
            }
        }
        $grader = !empty($correct) ? implode(' -> ', $correct) : null;
        return self::xml_essay($q, $name, $prompt, $grader);
    }

    private static function xml_essay($q, $name, $text, $graderinfo) {
        if ($graderinfo === null) {
            $ca = $q['correct_answer'] ?? '';
            $graderinfo = is_array($ca) ? implode(', ', $ca) : (string) $ca;
        }

        $xml  = '  <question type="essay">' . "\n";
        $xml .= self::xml_head($name, $text);
        $xml .= '    <defaultgrade>1.0000000</defaultgrade>' . "\n";
        $xml .= '    <responseformat>editor</responseformat>' . "\n";
        $xml .= '    <responserequired>1</responserequired>' . "\n";
        $xml .= '    <responsefieldlines>10</responsefieldlines>' . "\n";
        $xml .= '    <attachments>0</attachments>' . "\n";
        if (trim((string) $graderinfo) !== '') {
            $xml .= '    <graderinfo format="html"><text>' . self::cdata($graderinfo) . '</text></graderinfo>' . "\n";
        }
        $xml .= '  </question>' . "\n";
        return $xml;
    }

    /** Is a question type plugin installed on this site? */
    private static function qtype_installed($qtype) {
        try {
            if (class_exists('\question_bank') && method_exists('\question_bank', 'is_qtype_installed')) {
                return \question_bank::is_qtype_installed($qtype);
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }

    private static function xml_head($name, $text) {
        return '    <name><text>' . self::cdata($name) . '</text></name>' . "\n"
             . '    <questiontext format="html"><text>' . self::cdata(nl2br(s($text), false)) . '</text></questiontext>' . "\n";
    }

    /** Wrap in CDATA, escaping any ]]> so the XML stays valid. */
    private static function cdata($str) {
        $str = str_replace(']]>', ']]]]><![CDATA[>', (string) $str);
        return '<![CDATA[' . $str . ']]>';
    }

    /**
     * Work out which option indices are correct. Copes with the answer being a
     * letter (A/B/C), a number, or the full option text.
     *
     * @return int[]
     */
    private static function resolve_correct($options, $raw) {
        $n = count($options);
        $values = is_array($raw) ? $raw : [$raw];
        $found = [];

        foreach ($values as $cv) {
            $cv = trim((string) $cv);
            if ($cv === '') {
                continue;
            }

            // A single letter points at a position: A=0, B=1, ...
            if (preg_match('/^[A-Za-z]$/', $cv)) {
                $idx = ord(core_text::strtoupper($cv)) - ord('A');
                if ($idx >= 0 && $idx < $n) {
                    $found[$idx] = true;
                    continue;
                }
            }

            // A plain number: try 1-based, then 0-based.
            if (preg_match('/^\d+$/', $cv)) {
                $num = (int) $cv;
                if ($num >= 1 && $num <= $n) {
                    $found[$num - 1] = true;
                    continue;
                }
                if ($num >= 0 && $num < $n) {
                    $found[$num] = true;
                    continue;
                }
            }

            // Otherwise match on the text itself.
            $cvn  = self::norm($cv);
            $cvns = self::norm(self::strip_one_prefix($cv));
            foreach ($options as $i => $opt) {
                $on  = self::norm($opt);
                $ons = self::norm(self::strip_one_prefix($opt));
                if ($on === $cvn || $ons === $cvn || $ons === $cvns || $on === $cvns) {
                    $found[$i] = true;
                }
            }
        }

        return array_keys($found);
    }

    /** Strip "A) " style prefixes, but only when every option has one. */
    private static function strip_prefixes($options) {
        $stripped = [];
        foreach ($options as $opt) {
            $s = self::strip_one_prefix($opt);
            if ($s === trim((string) $opt)) {
                return $options; // At least one option has no prefix: leave all alone.
            }
            $stripped[] = $s;
        }
        return $stripped;
    }

    private static function strip_one_prefix($s) {
        $s = trim((string) $s);
        if (preg_match('/^\(?[A-Za-z0-9]{1,2}[\)\.\:]\s+(.*)$/s', $s, $m)) {
            return trim($m[1]);
        }
        return $s;
    }

    private static function norm($str) {
        $str = core_text::strtolower(trim((string) $str));
        return preg_replace('/\s+/u', ' ', $str);
    }
}
