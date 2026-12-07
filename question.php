<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pathway.php';

$userId = require_login();
$pdo = get_db();
ensure_user_progress_initialized($pdo, $userId);

$slug = trim((string) ($_GET['concept'] ?? 'variables'));

$conceptStmt = $pdo->prepare("
    SELECT
        c.id AS concept_id,
        c.language,
        c.slug,
        c.name,
        cp.current_level
    FROM concepts c
    INNER JOIN concept_progress cp
        ON cp.concept_id = c.id AND cp.user_id = :user_id
    WHERE c.slug = :slug
    LIMIT 1
");
$conceptStmt->execute([
    ':user_id' => $userId,
    ':slug'    => $slug,
]);
$concept = $conceptStmt->fetch();

if (!$concept) {
    header('Location: dashboard.php');
    exit;
}

$conceptId = (int) $concept['concept_id'];
$level = (string) $concept['current_level'];

$qStmt = $pdo->prepare("
    SELECT q.id, q.prompt, q.code_snippet
    FROM questions q
    WHERE q.concept_id = :concept_id
      AND q.difficulty = :difficulty
      AND NOT EXISTS (
          SELECT 1
          FROM answer_attempts aa
          WHERE aa.user_id = :user_id
            AND aa.question_id = q.id
      )
    ORDER BY RAND()
    LIMIT 1
");
$qStmt->execute([
    ':concept_id' => $conceptId,
    ':difficulty' => $level,
    ':user_id'    => $userId,
]);
$question = $qStmt->fetch();

if (!$question) {
    header('Location: endpoint.php?concept=' . urlencode((string) $concept['slug']) . '&level=' . urlencode($level));
    exit;
}

$optStmt = $pdo->prepare("
    SELECT id, option_text
    FROM answer_options
    WHERE question_id = :question_id
    ORDER BY id ASC
");
$optStmt->execute([':question_id' => (int) $question['id']]);
$options = $optStmt->fetchAll();

// One-time submission token to prevent duplicate/double submissions
$attemptToken = bin2hex(random_bytes(16));
$_SESSION['pending_attempt'] = [
    'token'       => $attemptToken,
    'question_id' => (int) $question['id'],
    'concept_id'  => $conceptId,
    'difficulty'  => $level,
];

$showValidationError = isset($_GET['error']) && $_GET['error'] === 'missing_option';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Question | Codebridge</title>
    <link rel="stylesheet" href="login.css">
</head>
<body>
    <?php render_header(true); ?>

    <div class="container">
        <div class="page">
            <div class="question-meta">
                <span class="eyebrow" style="margin:0"><?= e(strtoupper((string) $concept['language'])) ?></span>
                <span class="level-badge"><?= e((string) $concept['name']) ?></span>
                <span class="level-badge <?= e(level_badge_class($level)) ?>">Level: <?= e($level) ?></span>
            </div>

            <form action="check_answer.php" method="post" novalidate>
                <input type="hidden" name="attempt_token" value="<?= e($attemptToken) ?>">
                <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">

                <section class="card" aria-labelledby="q-text">
                    <fieldset>
                        <legend id="q-text" class="question-text"><?= e((string) $question['prompt']) ?></legend>

                        <?php if (!empty($question['code_snippet'])): ?>
                            <pre class="code"><?= e((string) $question['code_snippet']) ?></pre>
                        <?php endif; ?>

                        <?php foreach ($options as $opt): ?>
                            <label class="option">
                                <input type="radio" name="option_id" value="<?= (int) $opt['id'] ?>" required>
                                <code><?= e((string) $opt['option_text']) ?></code>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <div class="form-error" role="alert"<?= $showValidationError ? '' : ' hidden' ?>>
                        Please choose one of the answers before submitting.
                    </div>

                    <button type="submit">Submit answer</button>
                </section>
            </form>
        </div>
    </div>

    <?php render_footer(); ?>
</body>
</html>
