<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pathway.php';

$userId = require_login();
$pdo = get_db();

/**
 * Resolve feedback heading and body text for an attempt row.
 *
 * @return array{title:string, body:string}
 */
function resolve_attempt_feedback(array $attempt): array
{
    $isCorrect = ((int) $attempt['is_correct'] === 1);
    $body = trim((string) ($attempt['chosen_explanation'] ?? ''));

    if ($body === '' && !empty($attempt['hint_text'])) {
        $title = !empty($attempt['hint_title']) ? (string) $attempt['hint_title'] : 'Helpful hint';
        $body = (string) $attempt['hint_text'];
    } elseif ($isCorrect) {
        $title = 'Why this works';
        if ($body === '') {
            $body = 'Your selection matches what this question is asking for.';
        }
    } else {
        $title = "Why this isn't right";
        if ($body === '') {
            $body = 'Review how Python syntax and logic apply to this question before continuing.';
        }
    }

    return ['title' => $title, 'body' => $body];
}

/**
 * Build a contextual subtitle for a reviewed question.
 */
function feedback_question_subtitle(array $attempt): string
{
    $level = (string) $attempt['difficulty'];
    if (!empty($attempt['code_snippet'])) {
        return ($level === 'Debug')
            ? 'Review the code snippet and see what caused the issue.'
            : 'Trace the code line by line to see why this answer applies.';
    }

    return match ($level) {
        'Recall' => 'Review the Python rule or concept tested in this question.',
        'Apply'  => 'Review how this Python expression or snippet works.',
        'Debug'  => 'Review the mistake and why it happens.',
        default  => 'Review your answer and explanation.',
    };
}

/**
 * Fetch answer options for one or more question IDs, grouped by question_id.
 *
 * @param int[] $questionIds
 * @return array<int, array<int, array<string, mixed>>>
 */
function fetch_options_by_question(PDO $pdo, array $questionIds): array
{
    $uniqueIds = array_values(array_unique(array_map('intval', $questionIds)));
    if ($uniqueIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($uniqueIds), '?'));
    $stmt = $pdo->prepare("
        SELECT id, question_id, option_text, is_correct
        FROM answer_options
        WHERE question_id IN ({$placeholders})
        ORDER BY question_id ASC, id ASC
    ");
    $stmt->execute($uniqueIds);

    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $qid = (int) $row['question_id'];
        $grouped[$qid][] = $row;
    }

    return $grouped;
}

$letters = ['A', 'B', 'C', 'D', 'E', 'F'];
$isReviewMode = isset($_GET['review']) && $_GET['review'] === '1';

if ($isReviewMode) {
    $conceptSlug = trim((string) ($_GET['concept'] ?? ''));
    $levelFilter = trim((string) ($_GET['level'] ?? ''));
    if ($levelFilter !== '' && !in_array($levelFilter, LEVELS, true)) {
        $levelFilter = '';
    }

    $where = ['aa.user_id = :user_id'];
    $params = [':user_id' => $userId];

    if ($conceptSlug !== '') {
        $where[] = 'c.slug = :concept_slug';
        $params[':concept_slug'] = $conceptSlug;
    }
    if ($levelFilter !== '') {
        $where[] = 'aa.difficulty = :difficulty';
        $params[':difficulty'] = $levelFilter;
    }

    $sql = "
        SELECT
            aa.id,
            aa.user_id,
            aa.question_id,
            aa.difficulty,
            aa.selected_option_id,
            aa.is_correct,
            aa.level_after,
            aa.correct_streak_after,
            aa.incorrect_streak_after,
            aa.answered_at,
            q.prompt,
            q.code_snippet,
            c.language,
            c.slug AS concept_slug,
            c.name AS concept_name,
            chosen.option_text AS chosen_text,
            chosen.explanation AS chosen_explanation,
            mh.title AS hint_title,
            mh.hint_text,
            correct_opt.option_text AS correct_text
        FROM answer_attempts aa
        INNER JOIN questions q ON q.id = aa.question_id
        INNER JOIN concepts c ON c.id = aa.concept_id
        INNER JOIN answer_options chosen ON chosen.id = aa.selected_option_id
        LEFT JOIN misconception_hints mh ON mh.id = chosen.hint_id
        LEFT JOIN answer_options correct_opt
            ON correct_opt.question_id = q.id AND correct_opt.is_correct = 1
        WHERE " . implode(' AND ', $where) . "
        ORDER BY aa.answered_at ASC, aa.id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $attempts = $stmt->fetchAll();

    $optionsByQuestion = fetch_options_by_question(
        $pdo,
        array_column($attempts, 'question_id')
    );

    $totalAttempts = count($attempts);
    $correctCount = 0;
    foreach ($attempts as $row) {
        if ((int) $row['is_correct'] === 1) {
            $correctCount++;
        }
    }
    $incorrectCount = $totalAttempts - $correctCount;

    $activeSlug = $conceptSlug !== ''
        ? $conceptSlug
        : ($attempts[0]['concept_slug'] ?? '');
    $activeLevel = $levelFilter !== ''
        ? $levelFilter
        : ($attempts[0]['difficulty'] ?? '');
    $headerConceptName = $attempts[0]['concept_name'] ?? ($conceptSlug !== '' ? ucfirst($conceptSlug) : 'All Concepts');

    render_page_open('CodeConcepts | Feedback Review', true);
    ?>

    <div class="app-shell">
        <?php render_app_sidebar($pdo, $userId, (string) $activeSlug, (string) $activeLevel); ?>

        <main class="main-area">
            <div class="review-header">
                <div>
                    <div class="eyebrow">
                        <?= e(strtoupper((string) $headerConceptName)) ?>
                        <?php if ($activeLevel !== ''): ?>
                            / <?= e(strtoupper((string) $activeLevel)) ?>
                        <?php endif; ?>
                        &middot; Feedback Review
                    </div>
                    <h1>Review your feedback</h1>
                    <p class="page-sub" style="margin-bottom:0">
                        <?php if ($totalAttempts > 0): ?>
                            Showing all <?= $totalAttempts ?> answered question<?= $totalAttempts === 1 ? '' : 's' ?>
                            (<?= $correctCount ?> correct, <?= $incorrectCount ?> to review).
                        <?php else: ?>
                            No answered questions found for this selection yet.
                        <?php endif; ?>
                    </p>
                </div>
                <a class="btn-outline-sm" href="dashboard.php">&larr; Back to dashboard</a>
            </div>

            <?php if ($totalAttempts === 0): ?>
                <div class="prompt-card" style="max-width: 620px;">
                    <h2>Nothing to review yet</h2>
                    <div class="choose-hint">Answer a question first and your feedback will appear here.</div>
                    <a class="btn-forest btn-forest-sm" href="dashboard.php">Go to dashboard &rarr;</a>
                </div>
            <?php else: ?>
                <?php foreach ($attempts as $index => $attempt): ?>
                    <?php
                    $isCorrect = ((int) $attempt['is_correct'] === 1);
                    $levelShown = (string) $attempt['difficulty'];
                    $fb = resolve_attempt_feedback($attempt);
                    $allOptions = $optionsByQuestion[(int) $attempt['question_id']] ?? [];

                    $correctLetter = '';
                    foreach ($allOptions as $optIdx => $o) {
                        if ((int) $o['is_correct'] === 1) {
                            $correctLetter = $letters[$optIdx] ?? '';
                            break;
                        }
                    }
                    ?>
                    <article class="review-attempt-block" aria-label="Question <?= $index + 1 ?> review">
                        <div class="workspace-grid">
                            <section aria-label="Question <?= $index + 1 ?>">
                                <div class="eyebrow">
                                    Question <?= $index + 1 ?> of <?= $totalAttempts ?> &middot; <?= e(strtoupper((string) $attempt['concept_name'])) ?> / <?= e(strtoupper($levelShown)) ?>
                                </div>
                                <h2 class="question-title"><?= e((string) $attempt['prompt']) ?></h2>
                                <p class="question-sub"><?= e(feedback_question_subtitle($attempt)) ?></p>

                                <?php if (!empty($attempt['code_snippet'])): ?>
                                    <?php $lines = preg_split("/\r\n|\n|\r/", (string) $attempt['code_snippet']) ?: []; ?>
                                    <div class="code-card">
                                        <div class="code-card-head">
                                            <span>Read the code</span>
                                            <span><?= e((string) $attempt['language']) ?></span>
                                        </div>
                                        <pre class="code-lines"><?php foreach ($lines as $i => $line): ?><span class="code-line<?= $i === 1 ? ' highlight' : '' ?>"><span class="line-num"><?= $i + 1 ?></span><code><?= e($line) ?></code></span><?php endforeach; ?></pre>
                                    </div>
                                <?php endif; ?>

                                <div class="prompt-card">
                                    <h2>Your response</h2>
                                    <div class="choose-hint">Highlighted with the option you chose.</div>

                                    <?php foreach ($allOptions as $idx => $o): ?>
                                        <?php
                                        $letter = $letters[$idx] ?? (string) ($idx + 1);
                                        $isChosen = ((int) $o['id'] === (int) $attempt['selected_option_id']);
                                        $rowStyle = '';
                                        if ($isChosen && !$isCorrect) {
                                            $rowStyle = 'border-color:var(--warn-border);background:var(--bg-warn-soft);';
                                        } elseif ($isChosen && $isCorrect) {
                                            $rowStyle = 'border-color:var(--forest);background:var(--bg-success-soft);';
                                        }
                                        ?>
                                        <div class="choice-row" style="<?= $rowStyle ?>">
                                            <span class="choice-left">
                                                <span class="choice-letter"><?= e($letter) ?></span>
                                                <code><?= e((string) $o['option_text']) ?></code>
                                            </span>
                                            <?php if ($isChosen): ?>
                                                <span class="choice-tag<?= $isCorrect ? ' is-correct' : '' ?>">Your answer</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>

                            <aside class="feedback-panel" aria-label="Feedback for question <?= $index + 1 ?>">
                                <div class="eyebrow">Feedback</div>
                                <h2><?= $isCorrect ? 'Nice work' : 'Let&rsquo;s work it out' ?></h2>
                                <p class="feedback-sub">Clear rules. Helpful explanations.</p>

                                <div class="fb-callout<?= $isCorrect ? ' is-correct' : '' ?>" role="status">
                                    <div class="fb-status"><?= $isCorrect ? '&#10003; Nice work' : '&#9432; Not quite yet' ?></div>
                                    <h3><?= e($fb['title']) ?></h3>
                                    <p><?= e($fb['body']) ?></p>
                                </div>

                                <?php if (!$isCorrect && !empty($attempt['correct_text'])): ?>
                                    <div class="correct-box">
                                        <div class="correct-box-head">&#10003; Correct answer<?= $correctLetter !== '' ? ': ' . e($correctLetter) : '' ?></div>
                                        <div class="correct-expr-row">
                                            <code><?= e((string) $attempt['correct_text']) ?></code>
                                            <span class="correct-expr-sub">Expected option</span>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="rule-box" style="margin-bottom:0">
                                    <strong>Result after this question</strong>
                                    Correct in a row: <?= (int) $attempt['correct_streak_after'] ?> &nbsp;|&nbsp; Incorrect in a row: <?= (int) $attempt['incorrect_streak_after'] ?>
                                    <?php if ((string) $attempt['level_after'] !== $levelShown): ?>
                                        <br><strong>Level updated to <?= e((string) $attempt['level_after']) ?></strong>
                                    <?php endif; ?>
                                </div>
                            </aside>
                        </div>
                    </article>
                <?php endforeach; ?>

                <div class="review-footer-actions">
                    <a class="btn-forest btn-forest-sm" href="dashboard.php">&larr; Back to dashboard</a>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <?php
    render_page_close();
    exit;
}

$attemptId = filter_input(INPUT_GET, 'attempt_id', FILTER_VALIDATE_INT)
    ?: (int) ($_SESSION['last_feedback_attempt_id'] ?? 0);

if (!$attemptId) {
    redirect('dashboard.php');
}

$stmt = $pdo->prepare("
    SELECT
        aa.id,
        aa.user_id,
        aa.question_id,
        aa.difficulty,
        aa.selected_option_id,
        aa.is_correct,
        aa.level_after,
        aa.correct_streak_after,
        aa.incorrect_streak_after,
        q.prompt,
        q.code_snippet,
        c.language,
        c.slug AS concept_slug,
        c.name AS concept_name,
        chosen.option_text AS chosen_text,
        chosen.explanation AS chosen_explanation,
        mh.title AS hint_title,
        mh.hint_text,
        correct_opt.option_text AS correct_text
    FROM answer_attempts aa
    INNER JOIN questions q ON q.id = aa.question_id
    INNER JOIN concepts c ON c.id = aa.concept_id
    INNER JOIN answer_options chosen ON chosen.id = aa.selected_option_id
    LEFT JOIN misconception_hints mh ON mh.id = chosen.hint_id
    LEFT JOIN answer_options correct_opt
        ON correct_opt.question_id = q.id AND correct_opt.is_correct = 1
    WHERE aa.id = :attempt_id AND aa.user_id = :user_id
    LIMIT 1
");
$stmt->execute([
    ':attempt_id' => $attemptId,
    ':user_id'    => $userId,
]);
$attempt = $stmt->fetch();

if (!$attempt) {
    http_response_code(403);
    echo 'Access denied or attempt not found.';
    exit;
}

$optionsByQuestion = fetch_options_by_question($pdo, [(int) $attempt['question_id']]);
$allOptions = $optionsByQuestion[(int) $attempt['question_id']] ?? [];

$isCorrect = ((int) $attempt['is_correct'] === 1);
$levelShown = (string) $attempt['difficulty'];
$fb = resolve_attempt_feedback($attempt);

$correctLetter = '';
foreach ($allOptions as $idx => $o) {
    if ((int) $o['is_correct'] === 1) {
        $correctLetter = $letters[$idx] ?? '';
        break;
    }
}

$streakPercent = min(100, (int) round((max((int) $attempt['correct_streak_after'], (int) $attempt['incorrect_streak_after']) / 3) * 100));

render_page_open('CodeConcepts | Feedback', true);
?>

<div class="app-shell">
    <?php render_app_sidebar($pdo, $userId, (string) $attempt['concept_slug'], $levelShown); ?>

    <main class="main-area">
        <div class="workspace-grid">
            <section aria-label="Question review">
                <div class="eyebrow"><?= e(strtoupper((string) $attempt['concept_name'])) ?> / <?= e(strtoupper($levelShown)) ?></div>
                <h1 class="question-title"><?= e((string) $attempt['prompt']) ?></h1>
                <p class="question-sub"><?= e(feedback_question_subtitle($attempt)) ?></p>

                <?php if (!empty($attempt['code_snippet'])): ?>
                    <?php $lines = preg_split("/\r\n|\n|\r/", (string) $attempt['code_snippet']) ?: []; ?>
                    <div class="code-card">
                        <div class="code-card-head">
                            <span>Read the code</span>
                            <span><?= e((string) $attempt['language']) ?></span>
                        </div>
                        <pre class="code-lines"><?php foreach ($lines as $i => $line): ?><span class="code-line<?= $i === 1 ? ' highlight' : '' ?>"><span class="line-num"><?= $i + 1 ?></span><code><?= e($line) ?></code></span><?php endforeach; ?></pre>
                    </div>
                <?php endif; ?>

                <div class="prompt-card">
                    <h2><?= e((string) $attempt['prompt']) ?></h2>
                    <div class="choose-hint">Choose one answer.</div>

                    <?php foreach ($allOptions as $idx => $o): ?>
                        <?php
                        $letter = $letters[$idx] ?? (string) ($idx + 1);
                        $isChosen = ((int) $o['id'] === (int) $attempt['selected_option_id']);
                        ?>
                        <div class="choice-row" style="<?= $isChosen && !$isCorrect ? 'border-color:var(--warn-border);background:var(--bg-warn-soft);' : ($isChosen && $isCorrect ? 'border-color:var(--forest);background:var(--bg-success-soft);' : '') ?>">
                            <span class="choice-left">
                                <span class="choice-letter"><?= e($letter) ?></span>
                                <code><?= e((string) $o['option_text']) ?></code>
                            </span>
                            <?php if ($isChosen): ?>
                                <span class="choice-tag<?= $isCorrect ? ' is-correct' : '' ?>">Your answer</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <aside class="feedback-panel" aria-label="Feedback">
                <div class="eyebrow">Feedback</div>
                <h2>Let&rsquo;s work it out</h2>
                <p class="feedback-sub">Clear rules. Helpful explanations.</p>

                <div class="fb-callout<?= $isCorrect ? ' is-correct' : '' ?>" role="status">
                    <div class="fb-status"><?= $isCorrect ? '&#10003; Nice work' : '&#9432; Not quite yet' ?></div>
                    <h3><?= e($fb['title']) ?></h3>
                    <p><?= e($fb['body']) ?></p>
                </div>

                <?php if (!$isCorrect && !empty($attempt['correct_text'])): ?>
                    <div class="correct-box">
                        <div class="correct-box-head">&#10003; Correct answer<?= $correctLetter !== '' ? ': ' . e($correctLetter) : '' ?></div>
                        <div class="correct-expr-row">
                            <code><?= e((string) $attempt['correct_text']) ?></code>
                            <span class="correct-expr-sub">Expected option</span>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="rule-box">
                    <strong>Streak status</strong>
                    Correct in a row: <?= (int) $attempt['correct_streak_after'] ?> &nbsp;|&nbsp; Incorrect in a row: <?= (int) $attempt['incorrect_streak_after'] ?>
                    <?php if ((string) $attempt['level_after'] !== $levelShown): ?>
                        <br><strong>Level updated to <?= e((string) $attempt['level_after']) ?></strong>
                    <?php endif; ?>
                </div>

                <a class="btn-forest" href="question.php?concept=<?= urlencode((string) $attempt['concept_slug']) ?>">
                    Try another &rarr;
                </a>

                <div class="level-progress-box">
                    <div class="level-progress-top">
                        <span>Your progress at <?= e($levelShown) ?></span>
                        <span><?= (int) $attempt['correct_streak_after'] ?>/3 streak</span>
                    </div>
                    <div class="progress-track" style="margin-bottom:0">
                        <div class="progress-fill" style="width: <?= $streakPercent ?>%"></div>
                    </div>
                    <div class="level-progress-foot">
                        &#10003; Answer checked. Let&rsquo;s look at the rule together.
                    </div>
                </div>
            </aside>
        </div>
    </main>
</div>

<?php render_page_close(); ?>
