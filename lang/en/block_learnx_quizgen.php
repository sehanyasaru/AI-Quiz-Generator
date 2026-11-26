<?php
// LearnX AI Quiz Gen - English strings.

defined('MOODLE_INTERNAL') || die();

// ─── Plugin identity ─────────────────────────────────────────────────────────
$string['pluginname'] = 'LearnX AI Quiz Gen';
$string['schoolname'] = 'LearnX AI Quiz Gen';
$string['blocktagline'] = 'Generate quiz questions from your teaching material with AI.';
$string['learnx_quizgen:addinstance'] = 'Add a new AI Quiz Generator block';
$string['learnx_quizgen:myaddinstance'] = 'Add a new AI Quiz Generator block to the Dashboard';
$string['learnx_quizgen:generate'] = 'Generate quiz questions with the AI Quiz Generator';
$string['privacy:metadata'] = 'The LearnX AI Quiz Gen stores generated questions in the user session only until they are imported or discarded. Source text supplied by the teacher is sent to the OpenAI API to generate questions.';

// ─── Admin settings ──────────────────────────────────────────────────────────
$string['settings_intro_heading'] = 'OpenAI connection';
$string['settings_intro_desc'] = 'This plugin generates questions by calling the OpenAI API directly from PHP. No separate service is required. Enter your API key below to activate the plugin.';
$string['settings_apikey'] = 'OpenAI API key';
$string['settings_apikey_desc'] = 'Your secret API key from <a href="https://platform.openai.com/api-keys" target="_blank">platform.openai.com/api-keys</a>. It usually begins with "sk-". The key is stored in the Moodle configuration and is never shown to teachers or students.';
$string['settings_model'] = 'Model';
$string['settings_model_desc'] = 'Which OpenAI model writes the questions. gpt-4o-mini is fast and inexpensive; gpt-4o produces sharper distinctions between difficulty levels.';
$string['settings_apiurl'] = 'API endpoint';
$string['settings_apiurl_desc'] = 'Leave this at the default unless you route requests through a proxy or an Azure OpenAI gateway.';
$string['settings_maxquestions'] = 'Maximum questions per run';
$string['settings_maxquestions_desc'] = 'The largest number of questions a teacher may request in one generation. Large runs are split into several API calls automatically.';
$string['settings_batchsize'] = 'Questions per API call';
$string['settings_batchsize_desc'] = 'How many questions to request in a single call to the model. Ten is a good balance; lower it if long runs time out.';
$string['settings_ocr_heading'] = 'OCR for scanned PDFs';
$string['settings_ocr_desc'] = 'When a PDF has no text layer (a scanned or photographed document), the plugin can read it with OCR. This needs the poppler-utils and tesseract-ocr packages installed on the server.';
$string['settings_enableocr'] = 'Enable OCR';
$string['settings_enableocr_desc'] = 'Read scanned, image-only PDFs using OCR. OCR is slower than normal text extraction. Turn this off if the server does not have the OCR tools installed.';
$string['settings_pdftoppm'] = 'Path to pdftoppm';
$string['settings_pdftoppm_desc'] = 'Full path to the pdftoppm program (part of poppler-utils), used to convert PDF pages to images for OCR. Usually /usr/bin/pdftoppm.';
$string['settings_tesseract'] = 'Path to tesseract';
$string['settings_tesseract_desc'] = 'Full path to the tesseract OCR program. Usually /usr/bin/tesseract. Install with: sudo apt install tesseract-ocr.';
$string['settings_ocrlanguage'] = 'OCR language';
$string['settings_ocrlanguage_desc'] = 'Tesseract language code, for example "eng" for English. Install extra languages with the corresponding tesseract language package.';
$string['settings_ocrmaxpages'] = 'Maximum pages to OCR';
$string['settings_ocrmaxpages_desc'] = 'The largest number of pages to read from a scanned PDF. OCR is slow, so this caps the work per document.';
$string['settings_ocrdpi'] = 'OCR resolution (DPI)';
$string['settings_ocrdpi_desc'] = 'Resolution used when converting pages to images for OCR. 200 is a good balance; higher is more accurate but slower.';
$string['settings_timeout'] = 'API timeout (seconds)';
$string['settings_timeout_desc'] = 'How long to wait for each API call before giving up.';
$string['gotosettings'] = 'Enter the API key';

// ─── Block body ──────────────────────────────────────────────────────────────
$string['opengenerator'] = 'Open quiz generator';

// ─── Generator form ──────────────────────────────────────────────────────────
$string['generatenew'] = 'Generate new questions';
$string['sourcetext'] = 'Source text / content';
$string['sourceplaceholder'] = 'Paste lecture notes, a textbook passage, or any teaching material here...';
$string['orupload'] = 'Or upload a document';
$string['supportedformats'] = 'Supported formats: PDF, DOCX, TXT. Maximum size 10 MB. An uploaded document replaces the text above.';
$string['questiontype'] = 'Question type';
$string['numquestions'] = 'How many';
$string['maxn'] = 'Up to {$a}';
$string['difficulty'] = 'Difficulty';
$string['gradelevel'] = 'Grade level';
$string['replaceprevious'] = 'Replace the questions already generated (otherwise the new ones are added to them)';
$string['generatebutton'] = 'Generate questions';
$string['generatehint'] = 'Large batches are split into several requests automatically, so this can take a minute.';

// ─── Question type groups and labels ─────────────────────────────────────────
$string['group_basic'] = 'Basic types';
$string['group_advanced'] = 'Advanced types';
$string['group_extended'] = 'Extended response';
$string['qt_multichoice'] = 'Multiple choice (single answer)';
$string['qt_multiresponse'] = 'Multiple response (select all that apply)';
$string['qt_shortanswer'] = 'Short answer';
$string['qt_truefalse'] = 'True / false';
$string['qt_essay'] = 'Essay / extended response';
$string['qt_matching'] = 'Matching';
$string['qt_fillinblank'] = 'Fill in the blank';
$string['qt_casestudy'] = 'Case study / scenario based';
$string['qt_ordering'] = 'Ordering / sequencing';

// ─── Difficulty and grade levels ─────────────────────────────────────────────
$string['diff_mixed'] = 'Mixed';
$string['diff_easy'] = 'Easy - recall';
$string['diff_medium'] = 'Medium - understanding';
$string['diff_hard'] = 'Hard - analysis';
$string['grade_none'] = 'Not specified';
$string['grade_7'] = 'Grade 7';
$string['grade_8'] = 'Grade 8';
$string['grade_9'] = 'Grade 9';
$string['grade_10'] = 'Grade 10';
$string['grade_11'] = 'Grade 11';
$string['grade_12'] = 'Grade 12';

// ─── Question display ────────────────────────────────────────────────────────
$string['generatedquestions'] = 'Generated questions';
$string['noquestionsyet'] = 'No questions have been generated yet. Use the form below to create some.';
$string['questionn'] = 'Question {$a}';
$string['questiontext'] = 'Question text';
$string['correctanswer'] = 'Answer';
$string['options'] = 'Options';
$string['pairs'] = 'Matching pairs';
$string['items'] = 'Items to order';
$string['subquestions'] = 'Sub-questions';
$string['edit'] = 'Edit';
$string['delete'] = 'Delete';
$string['savechanges'] = 'Save changes';
$string['cancel'] = 'Cancel';
$string['addtoqbank'] = 'Add all to question bank';
$string['downloadpdf'] = 'Download as PDF';
$string['clearall'] = 'Clear all';

// ─── Confirmations ───────────────────────────────────────────────────────────
$string['confirm_qbank'] = 'Add every question shown above to this course question bank?';
$string['confirm_delete'] = 'Delete this question?';
$string['confirm_clear'] = 'Delete all generated questions? This cannot be undone.';

// ─── Messages ────────────────────────────────────────────────────────────────
$string['msg_generated'] = 'Generated {$a->count} question(s). You now have {$a->total} in total.';
$string['msg_extracted'] = 'Document processed. {$a} characters of text extracted.';
$string['msg_deleted'] = 'Question deleted.';
$string['msg_cleared'] = 'All generated questions were cleared.';
$string['msg_saved'] = 'Your changes were saved.';
$string['msg_imported'] = 'Added {$a->count} question(s) to the question bank category "{$a->category}". Open the <a href="{$a->bankurl}">question bank</a> to review them.';
$string['msg_importpartial'] = 'Added {$a->count} question(s) to "{$a->category}" ({$a->skipped} could not be converted). Open the <a href="{$a->bankurl}">question bank</a> to review them.';

// ─── Question bank ───────────────────────────────────────────────────────────
$string['qbank_categoryname'] = 'LearnX AI Generated Questions';
$string['qbank_categoryinfo'] = 'Questions created by the LearnX AI Quiz Gen.';
$string['qbank_questionprefix'] = 'LearnX Q';
$string['qbank_orderingprompt'] = 'Arrange the following items into the correct order:';

// ─── Errors ──────────────────────────────────────────────────────────────────
$string['error_noapikey'] = 'The OpenAI API key has not been set. A site administrator must enter it in the plugin settings before questions can be generated.';
$string['error_invalidtype'] = 'That question type is not valid.';
$string['error_uploadtoobig'] = 'The file "{$a->name}" is larger than this server allows for uploads (PHP upload_max_filesize is {$a->limit}, post_max_size is {$a->post}). Ask your administrator to raise those PHP settings, or upload a smaller file.';
$string['error_uploadpartial'] = 'The file was only partially uploaded. Please try again.';
$string['error_uploadserver'] = 'The server could not save the uploaded file (PHP upload error {$a}). Check that the PHP temporary upload directory exists and is writable.';
$string['error_uploadcode'] = 'The file could not be uploaded (PHP upload error code {$a}).';
$string['error_extractempty'] = 'No text could be read from "{$a}". If it is a scanned PDF it contains images rather than text, so please use a DOCX or TXT file instead.';
$string['error_extractclean'] = 'The document text ({$a} characters) could not be processed. This is usually caused by unusual characters in the file. Please try saving it as a plain TXT file and uploading that.';
$string['error_nosource'] = 'Please paste some source text or upload a document first.';
$string['error_textshort'] = 'The source text is too short. At least {$a} characters are needed to write good questions.';
$string['error_noquestions'] = 'There are no generated questions to use yet.';
$string['error_nogenerated'] = 'The AI did not return any usable questions. Try again, or use a longer piece of source text.';
$string['error_connection'] = 'Could not reach the OpenAI API: {$a}. Check the server internet connection and any firewall rules.';
$string['error_api'] = 'The OpenAI API rejected the request: {$a}';
$string['error_badresponse'] = 'The OpenAI API returned an unexpected response.';
$string['error_badjson'] = 'The AI response could not be read as valid JSON. Please try again.';
$string['error_upload'] = 'The file could not be uploaded. Please try again.';
$string['error_filetoobig'] = 'That file is too large. The maximum size is 10 MB.';
$string['error_badformat'] = 'Files of type "{$a}" are not supported. Please use PDF, DOCX or TXT.';
$string['error_readfile'] = 'The uploaded file could not be read.';
$string['error_nozip'] = 'The PHP ZipArchive extension is not available, so DOCX files cannot be read on this server.';
$string['error_baddocx'] = 'That DOCX file could not be read. It may be corrupt or in an older .doc format.';
$string['error_nopdf'] = 'No text could be read from that PDF. It appears to be a scanned or image-only document and OCR could not read it. Check that OCR is enabled and the tesseract and poppler-utils tools are installed on the server, or upload a DOCX or TXT file instead.';
$string['error_nothingconverted'] = 'None of the questions could be converted into a Moodle question type.';
$string['error_importfailed'] = 'The questions could not be imported into the question bank: {$a}';
