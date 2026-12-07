<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pathway.php';

$userId = require_login();
$pdo = get_db();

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

$optStmt = $pdo->prepare("
    SELECT id, option_text, is_correct
    FROM answer_options
    WHERE question_id = :question_id
    ORDER BY id ASC
");
$optStmt->execute([':question_id' => (int) $attempt['question_id']]);
$allOptions = $optStmt->fetchAll();

$isCorrect = ((int) $attempt['is_correct'] === 1);
$levelShown = (string) $attempt['difficulty'];
$feedbackBody = trim((string) ($attempt['chosen_explanation'] ?? ''));

if ($feedbackBody === '' && !empty($attempt['hint_text'])) {
    $feedbackTitle = !empty($attempt['hint_title']) ? (string) $attempt['hint_title'] : 'Helpful hint';
    $feedbackBody = (string) $attempt['hint_text'];
} elseif ($isCorrect) {
    $feedbackTitle = 'Why this works';
    if ($feedbackBody === '') {
        $feedbackBody = 'Your selection matches what this question is asking for.';
    }
} else {
    $feedbackTitle = 'Why this isn\'t right';
    if ($feedbackBody === '') {
        $feedbackBody = 'Review how Python syntax and logic apply to this question before continuing.';
    }
}

$letters = ['A', 'B', 'C', 'D', 'E', 'F'];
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
                <p class="question-sub">Follow the value of score, one line at a time.</p>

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
                                <span class="choice-tag">Your answer</span>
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
                    <h3><?= e($feedbackTitle) ?></h3>
                    <p><?= e($feedbackBody) ?></p>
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