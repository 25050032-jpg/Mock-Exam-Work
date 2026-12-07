<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pathway.php';

$userId = require_login();
$pdo = get_db();

$attemptId = filter_input(INPUT_GET, 'attempt_id', FILTER_VALIDATE_INT)
    ?: (int) ($_SESSION['last_feedback_attempt_id'] ?? 0);

if (!$attemptId) {
    header('Location: dashboard.php');
    exit;
}

// Enforce ownership: only the signed-in user can view their attempt
$stmt = $pdo->prepare("
    SELECT
        aa.id,
        aa.user_id,
        aa.question_id,
        aa.difficulty,
        aa.is_correct,
        aa.level_after,
        aa.correct_streak_after,
        aa.incorrect_streak_after,
        q.prompt,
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

$isCorrect = ((int) $attempt['is_correct'] === 1);
$levelShown = (string) $attempt['difficulty'];
$feedbackTitle = $isCorrect ? "Why this works" : "Why this isn't right";
$feedbackBody  = trim((string) ($attempt['chosen_explanation'] ?? ''));

if ($feedbackBody === '' && !empty($attempt['hint_text'])) {
    $feedbackTitle = $attempt['hint_title'] ?: 'Helpful hint';
    $feedbackBody  = (string) $attempt['hint_text'];
} elseif ($feedbackBody === '') {
    $feedbackBody = $isCorrect
        ? 'Your selection matches what this question is asking for.'
        : 'Review how Python syntax and logic apply to this question before continuing.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback | Codebridge</title>
    <link rel="stylesheet" href="login.css">
</head>
<body>
    <?php render_header(true); ?>

    <div class="container">
        <div class="page">
            <div class="question-meta">
                <span class="eyebrow" style="margin:0"><?= e(strtoupper((string) $attempt['language'])) ?></span>
                <span class="level-badge"><?= e((string) $attempt['concept_name']) ?></span>
                <span class="level-badge <?= e(level_badge_class($levelShown)) ?>">Level: <?= e($levelShown) ?></span>
            </div>

            <section class="card" aria-labelledby="fb-h">
                <p class="question-text" style="color:var(--text)"><?= e((string) $attempt['prompt']) ?></p>

                <div class="chosen">
                    <span class="label">You chose:</span>
                    <pre class="code"><?= e((string) $attempt['chosen_text']) ?></pre>
                </div>

                <?php if ($isCorrect): ?>
                    <div class="result correct" role="status">
                        <h2 id="fb-h">Nice work — that's right</h2>
                        <p>Your answer matches the expected solution.</p>
                    </div>
                <?php else: ?>
                    <div class="result incorrect" role="status">
                        <h2 id="fb-h">Not quite - that's a good attempt to learn from</h2>
                        <p>This option does not match what the question asked for.</p>
                    </div>
                <?php endif; ?>

                <div class="hint-box">
                    <strong><?= e($feedbackTitle) ?></strong>
                    <?= e($feedbackBody) ?>
                </div>

                <?php if (!$isCorrect && !empty($attempt['correct_text'])): ?>
                    <div class="chosen">
                        <span class="label">Correct answer:</span>
                        <pre class="code"><?= e((string) $attempt['correct_text']) ?></pre>
                    </div>
                <?php endif; ?>

                <p class="pathway-note">
                    Correct in a row: <?= (int) $attempt['correct_streak_after'] ?>
                    &nbsp;|&nbsp;
                    Incorrect in a row: <?= (int) $attempt['incorrect_streak_after'] ?>
                    <?php if ((string) $attempt['level_after'] !== $levelShown): ?>
                        &nbsp;|&nbsp;
                        <strong>New level: <?= e((string) $attempt['level_after']) ?></strong>
                    <?php endif; ?>
                </p>

                <div class="actions">
                    <a class="btn" href="question.php?concept=<?= urlencode((string) $attempt['concept_slug']) ?>">Continue</a>
                    <a class="btn btn-secondary" href="dashboard.php">Back to dashboard</a>
                </div>
            </section>
        </div>
    </div>

    <?php render_footer(); ?>
</body>
</html>
