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
    redirect('dashboard.php');
}

$conceptId = (int) $concept['concept_id'];
$level = (string) $concept['current_level'];

$requestedLevel = trim((string) ($_GET['level'] ?? ''));
if ($requestedLevel !== '' && in_array($requestedLevel, LEVELS, true)) {
    if ($requestedLevel !== $level) {
        $switchStmt = $pdo->prepare("
            UPDATE concept_progress
            SET current_level = :level,
                correct_streak = 0,
                incorrect_streak = 0,
                streak_reset_at = NOW()
            WHERE user_id = :user_id AND concept_id = :concept_id
        ");
        $switchStmt->execute([
            ':level'      => $requestedLevel,
            ':user_id'    => $userId,
            ':concept_id' => $conceptId,
        ]);
    }
    $level = $requestedLevel;
}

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
    redirect('endpoint.php?concept=' . urlencode((string) $concept['slug']) . '&level=' . urlencode($level));
}

$optStmt = $pdo->prepare("
    SELECT id, option_text
    FROM answer_options
    WHERE question_id = :question_id
    ORDER BY id ASC
");
$optStmt->execute([':question_id' => (int) $question['id']]);
$options = $optStmt->fetchAll();

$attemptToken = bin2hex(random_bytes(16));
$_SESSION['pending_attempt'] = [
    'token'       => $attemptToken,
    'question_id' => (int) $question['id'],
    'concept_id'  => $conceptId,
    'difficulty'  => $level,
];

$showValidationError = isset($_GET['error']) && $_GET['error'] === 'missing_option';
$letters = ['A', 'B', 'C', 'D', 'E', 'F'];

render_page_open('CodeConcepts | ' . (string) $concept['name'], true);
?>

<div class="app-shell">
    <?php render_app_sidebar($pdo, $userId, (string) $concept['slug'], $level); ?>

    <main class="main-area">
        <div class="workspace-grid">
            <section aria-label="Question">
                <div class="eyebrow"><?= e(strtoupper((string) $concept['name'])) ?> / <?= e(strtoupper($level)) ?></div>
                <h1 class="question-title"><?= e((string) $question['prompt']) ?></h1>
                <?php
                if (!empty($question['code_snippet'])) {
                    $subText = ($level === 'Debug')
                        ? 'Read each line carefully to spot what is causing the error or unexpected output.'
                        : 'Trace the code line by line before choosing an answer.';
                } else {
                    $subText = match ($level) {
                        'Recall' => 'Think back to the Python rule or concept name.',
                        'Apply'  => 'Pick the expression or snippet that matches what is asked.',
                        'Debug'  => 'Identify the mistake and why it happens.',
                        default  => 'Select one option and check your reasoning.',
                    };
                }
                ?>
                <p class="question-sub"><?= e($subText) ?></p>

                <?php if (!empty($question['code_snippet'])): ?>
                    <?php $lines = preg_split("/\r\n|\n|\r/", (string) $question['code_snippet']) ?: []; ?>
                    <div class="code-card">
                        <div class="code-card-head">
                            <span>Read the code</span>
                            <span><?= e((string) $concept['language']) ?></span>
                        </div>
                        <pre class="code-lines"><?php foreach ($lines as $i => $line): ?><span class="code-line<?= $i === 1 ? ' highlight' : '' ?>"><span class="line-num"><?= $i + 1 ?></span><code><?= e($line) ?></code></span><?php endforeach; ?></pre>
                    </div>
                <?php endif; ?>

                <form action="check_answer.php" method="post" novalidate class="prompt-card">
                    <input type="hidden" name="attempt_token" value="<?= e($attemptToken) ?>">
                    <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">

                    <h2>Choose an answer</h2>
                    <div class="choose-hint">Select one option and check your reasoning.</div>

                    <?php if ($showValidationError): ?>
                        <div class="form-error-box" role="alert">
                            Please choose one of the answers before submitting.
                        </div>
                    <?php endif; ?>

                    <?php foreach ($options as $idx => $opt): ?>
                        <?php $letter = $letters[$idx] ?? (string) ($idx + 1); ?>
                        <label class="choice-row">
                            <span class="choice-left">
                                <input type="radio" name="option_id" value="<?= (int) $opt['id'] ?>" required>
                                <span class="choice-letter"><?= e($letter) ?></span>
                                <code><?= e((string) $opt['option_text']) ?></code>
                            </span>
                        </label>
                    <?php endforeach; ?>

                    <button type="submit" class="btn-forest" style="margin-top:0.5rem">Check answer &rarr;</button>
                </form>
            </section>

            <aside class="feedback-panel" aria-label="Feedback area">
                <div class="eyebrow">Feedback</div>
                <h2>Ready when you are</h2>
                <p class="feedback-sub">Clear rules. Helpful explanations.</p>
                <div class="rule-box">
                    <strong>How practice works</strong>
                    Pick an answer on the left to see why it works or what misconception it matches. Three in a row moves your level.
                </div>
            </aside>
        </div>
    </main>
</div>

<?php render_page_close(); ?>