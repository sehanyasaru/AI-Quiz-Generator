# LearnX AI Quiz Gen

A Moodle block that generates quiz questions from teaching material using AI and
imports them straight into the course question bank.

**Pure PHP.** The plugin calls the OpenAI API directly from PHP. There is no
Python service, no FastAPI endpoint, no local backend and nothing to keep running.
If Moodle can reach the internet, the plugin works.

## Requirements

- Moodle 4.1 or later (tested against the Moodle 5.x question bank)
- PHP with cURL (standard on any Moodle server)
- An OpenAI API key
- Optional: `poppler-utils` (`pdftotext`) for PDF uploads. DOCX and TXT need nothing.

## Installation

1. Copy the `learnx_quizgen` folder into `moodle/blocks/`, **or** install the ZIP
   via *Site administration → Plugins → Install plugins*.
2. Visit *Site administration → Notifications* and complete the upgrade.
3. Moodle opens the plugin settings page automatically. **Paste your OpenAI API key**
   and save. The plugin does nothing until this is set.
4. In any course, turn on *Edit mode* → *Add a block* → **LearnX Secondary School
   AI Quiz Generator**.

## Settings

| Setting | Purpose |
|---|---|
| OpenAI API key | Required. Stored in Moodle config, never shown to teachers. |
| Model | `gpt-4o-mini` (fast, cheap) or `gpt-4o` (sharper difficulty separation). |
| API endpoint | Change only for a proxy or Azure gateway. |
| Maximum questions per run | Ceiling per generation. Default 50. |
| Questions per API call | Batch size for large runs. Default 10. |
| API timeout | Seconds to wait per call. Default 120. |

## Usage

1. Open the block in a course → **Open quiz generator**.
2. Paste source text, or upload a PDF / DOCX / TXT.
3. Choose the question type, how many, difficulty and grade level.
4. **Generate questions** — review, edit or delete any of them.
5. **Add all to question bank** — they land in the *LearnX AI Generated Questions*
   category, ready to use in any quiz. Or **Download as PDF**.

## Question types

| Group | Types |
|---|---|
| Basic | Multiple choice, True/False, Short answer |
| Advanced | Multiple response, Matching, Fill in the blank |
| Extended | Essay, Case study, Ordering / sequencing |

All types import as native Moodle question types. Case study imports as an essay
with the sub-questions in the prompt and model answers in the grader information.
Ordering imports as a real ordering question when the contributed `qtype_ordering`
plugin is installed, and otherwise degrades to an essay.

## Generating large numbers of questions

Requests larger than the batch size are split into several API calls automatically.
Each batch is told which questions already exist so it covers different material
instead of repeating itself. Raise *Maximum questions per run* if you need more
than 50 at a time.

## Troubleshooting

**"The OpenAI API key has not been set"** — enter it in the plugin settings.

**"Could not reach the OpenAI API"** — the Moodle server has no outbound internet
access to `api.openai.com`. Check the firewall / security group. If Moodle uses a
proxy, ensure `$CFG->proxyhost` is configured; the plugin uses Moodle's own cURL
wrapper and respects it.

**"The OpenAI API rejected the request"** — usually an invalid key or no credit on
the OpenAI account. The exact API message is shown.

**PDF upload fails** — install `poppler-utils` (`sudo apt install poppler-utils`),
or use DOCX / TXT.

## Privacy

Source text supplied by the teacher is sent to OpenAI to generate questions.
Generated questions live in the user's session until imported or cleared. No
student data is sent anywhere.
