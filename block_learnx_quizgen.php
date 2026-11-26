<?php
// LearnX AI Quiz Gen - block class.

defined('MOODLE_INTERNAL') || die();

class block_learnx_quizgen extends block_base {

    public function init() {
        $this->title = get_string('pluginname', 'block_learnx_quizgen');
    }

    /** Show on course pages. */
    public function applicable_formats() {
        return [
            'course-view' => true,
            'site' => false,
            'my' => false,
        ];
    }

    /** One instance per course is enough. */
    public function instance_allow_multiple() {
        return false;
    }

    public function has_config() {
        return true;
    }

    public function get_content() {
        global $COURSE, $OUTPUT;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->footer = '';
        $this->content->text = '';

        $context = context_course::instance($COURSE->id);
        if (!has_capability('block/learnx_quizgen:generate', $context)) {
            return $this->content;
        }

        $out = html_writer::start_div('learnx-qg learnx-qg-block');
        $out .= html_writer::div(get_string('schoolname', 'block_learnx_quizgen'), 'lqg-logo');
        $out .= html_writer::div(get_string('blocktagline', 'block_learnx_quizgen'), 'lqg-sub');

        // Warn admins if the API key has not been set yet.
        $apikey = get_config('block_learnx_quizgen', 'apikey');
        if (trim((string) $apikey) === '') {
            $out .= $OUTPUT->notification(get_string('error_noapikey', 'block_learnx_quizgen'), 'warning');
            if (has_capability('moodle/site:config', context_system::instance())) {
                $settingsurl = new moodle_url('/admin/settings.php', ['section' => 'blocksettinglearnx_quizgen']);
                $out .= html_writer::link($settingsurl,
                    get_string('gotosettings', 'block_learnx_quizgen'), ['class' => 'lqg-btn lqg-btn-outline']);
            }
            $out .= html_writer::end_div();
            $this->content->text = $out;
            return $this->content;
        }

        $url = new moodle_url('/blocks/learnx_quizgen/generate.php', ['courseid' => $COURSE->id]);
        $out .= html_writer::link($url, get_string('opengenerator', 'block_learnx_quizgen'),
            ['class' => 'lqg-btn']);
        $out .= html_writer::end_div();

        $this->content->text = $out;
        return $this->content;
    }
}
