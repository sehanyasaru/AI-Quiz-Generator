<?php
// Admin settings. Because this file exists, Moodle shows this page immediately
// after the plugin is installed, which is where the OpenAI API key is entered.

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {

    $settings->add(new admin_setting_heading(
        'block_learnx_quizgen/intro',
        get_string('settings_intro_heading', 'block_learnx_quizgen'),
        get_string('settings_intro_desc', 'block_learnx_quizgen')
    ));

    // ── The API key. Required before the plugin can do anything. ─────────────
    $settings->add(new admin_setting_configpasswordunmask(
        'block_learnx_quizgen/apikey',
        get_string('settings_apikey', 'block_learnx_quizgen'),
        get_string('settings_apikey_desc', 'block_learnx_quizgen'),
        ''
    ));

    // ── Which model to use. ─────────────────────────────────────────────────
    $settings->add(new admin_setting_configselect(
        'block_learnx_quizgen/model',
        get_string('settings_model', 'block_learnx_quizgen'),
        get_string('settings_model_desc', 'block_learnx_quizgen'),
        'gpt-4o-mini',
        [
            'gpt-4o-mini' => 'gpt-4o-mini (fast, low cost)',
            'gpt-4o'      => 'gpt-4o (higher quality)',
            'gpt-4.1-mini' => 'gpt-4.1-mini',
            'gpt-4.1'     => 'gpt-4.1',
        ]
    ));

    // ── Endpoint. Editable so a proxy or Azure gateway can be used. ──────────
    $settings->add(new admin_setting_configtext(
        'block_learnx_quizgen/apiurl',
        get_string('settings_apiurl', 'block_learnx_quizgen'),
        get_string('settings_apiurl_desc', 'block_learnx_quizgen'),
        'https://api.openai.com/v1/chat/completions',
        PARAM_URL
    ));

    // ── Ceiling on questions per generation run. ─────────────────────────────
    $settings->add(new admin_setting_configtext(
        'block_learnx_quizgen/maxquestions',
        get_string('settings_maxquestions', 'block_learnx_quizgen'),
        get_string('settings_maxquestions_desc', 'block_learnx_quizgen'),
        '50',
        PARAM_INT
    ));

    // ── How many questions to request per API call when batching. ────────────
    $settings->add(new admin_setting_configtext(
        'block_learnx_quizgen/batchsize',
        get_string('settings_batchsize', 'block_learnx_quizgen'),
        get_string('settings_batchsize_desc', 'block_learnx_quizgen'),
        '10',
        PARAM_INT
    ));

    // ── OCR for scanned / image-only PDFs ────────────────────────────────────
    $settings->add(new admin_setting_heading(
        'block_learnx_quizgen/ocrheading',
        get_string('settings_ocr_heading', 'block_learnx_quizgen'),
        get_string('settings_ocr_desc', 'block_learnx_quizgen')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_learnx_quizgen/enableocr',
        get_string('settings_enableocr', 'block_learnx_quizgen'),
        get_string('settings_enableocr_desc', 'block_learnx_quizgen'),
        1
    ));

    $settings->add(new admin_setting_configexecutable(
        'block_learnx_quizgen/pathtopdftoppm',
        get_string('settings_pdftoppm', 'block_learnx_quizgen'),
        get_string('settings_pdftoppm_desc', 'block_learnx_quizgen'),
        '/usr/bin/pdftoppm'
    ));

    $settings->add(new admin_setting_configexecutable(
        'block_learnx_quizgen/pathtotesseract',
        get_string('settings_tesseract', 'block_learnx_quizgen'),
        get_string('settings_tesseract_desc', 'block_learnx_quizgen'),
        '/usr/bin/tesseract'
    ));

    $settings->add(new admin_setting_configtext(
        'block_learnx_quizgen/ocrlanguage',
        get_string('settings_ocrlanguage', 'block_learnx_quizgen'),
        get_string('settings_ocrlanguage_desc', 'block_learnx_quizgen'),
        'eng',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'block_learnx_quizgen/ocrmaxpages',
        get_string('settings_ocrmaxpages', 'block_learnx_quizgen'),
        get_string('settings_ocrmaxpages_desc', 'block_learnx_quizgen'),
        '30',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'block_learnx_quizgen/ocrdpi',
        get_string('settings_ocrdpi', 'block_learnx_quizgen'),
        get_string('settings_ocrdpi_desc', 'block_learnx_quizgen'),
        '200',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'block_learnx_quizgen/timeout',
        get_string('settings_timeout', 'block_learnx_quizgen'),
        get_string('settings_timeout_desc', 'block_learnx_quizgen'),
        '120',
        PARAM_INT
    ));
}
