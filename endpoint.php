<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pathway.php';

$userId = require_login();
$pdo = get_db();
ensure_user_progress_initialized($pdo, $userId);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'retry') {
    $postSlug = trim((string) ($_POST['concept'] ?? ''));
    $postLevel = trim((string) ($_POST['level'] ?? ''));

    if ($postSlug !== '' && in_array($postLevel, LEVELS, true)) {
        $cStmt = $pdo->prepare('SELECT id, slug FROM concepts WHERE slug = :slug LIMIT 1');
        $cStmt->execute([':slug' => $postSlug]);
        $targetConcept = $cStmt->fetch();

        if ($targetConcept) {
            $targetConceptId = (int) $targetConcept['id'];
            try {
                $pdo->beginTransaction();

                $delStmt = $pdo->prepare("
                    DELETE FROM answer_attempts
                    WHERE user_id = :user_id
                      AND concept_id = :concept_id
                      AND difficulty = :difficulty
                ");
                $delStmt->execute([
                    ':user_id'    => $userId,
                    ':concept_id' => $targetConceptId,
                    ':difficulty' => $postLevel,
                ]);

                $resetStmt = $pdo->prepare("
                    UPDATE concept_progress
                    SET current_level = :level,
                        correct_streak = 0,
                        incorrect_streak = 0,
                        streak_reset_at = NOW()
                    WHERE user_id = :user_id AND concept_id = :concept_id
                ");
                $resetStmt->execute([
                    ':level'      => $postLevel,
                    ':user_id'    => $userId,
                    ':concept_id' => $targetConceptId,
                ]);

                $pdo->commit();
                unset($_SESSION['pending_attempt']);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }

            redirect('question.php?concept=' . urlencode((string) $targetConcept['slug']) . '&level=' . urlencode($postLevel));
        }
    }

    redirect('dashboard.php');
}

$slug = trim((string) ($_GET['concept'] ?? 'variables'));
$level = trim((string) ($_GET['level'] ?? 'Recall'));
if (!in_array($level, LEVELS, true)) {
    $level = 'Recall';
}

$stmt = $pdo->prepare('SELECT id, name, slug FROM concepts WHERE slug = :slug LIMIT 1');
$stmt->execute([':slug' => $slug]);
$concept = $stmt->fetch();

$conceptName = $concept ? (string) $concept['name'] : 'this concept';
$attemptCount = 0;
$droppedFromLevel = null;

if ($concept) {
    $conceptId = (int) $concept['id'];

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM answer_attempts
        WHERE user_id = :user_id
          AND concept_id = :concept_id
          AND difficulty = :difficulty
    ");
    $countStmt->execute([
        ':user_id'    => $userId,
        ':concept_id' => $conceptId,
        ':difficulty' => $level,
    ]);
    $attemptCount = (int) $countStmt->fetchColumn();

    $lastStmt = $pdo->prepare("
        SELECT difficulty, level_after
        FROM answer_attempts
        WHERE user_id = :user_id
          AND concept_id = :concept_id
        ORDER BY answered_at DESC, id DESC
        LIMIT 1
    ");
    $lastStmt->execute([
        ':user_id'    => $userId,
        ':concept_id' => $conceptId,
    ]);
    $lastAttempt = $lastStmt->fetch();

    if (
        $lastAttempt &&
        (string) $lastAttempt['level_after'] === $level &&
        level_index((string) $lastAttempt['difficulty']) > level_index($level)
    ) {
        $droppedFromLevel = (string) $lastAttempt['difficulty'];
    }
}

$levelIdx = level_index($level);
$nextLevel = ($levelIdx < count(LEVELS) - 1) ? LEVELS[$levelIdx + 1] : null;
$isDroppedDown = ($droppedFromLevel !== null);

render_page_open('CodeConcepts | ' . ($isDroppedDown ? 'Switch level' : 'Level complete'), true);
?>

<div class="app-shell">
    <?php render_app_sidebar($pdo, $userId, (string) ($concept['slug'] ?? ''), $level); ?>

    <main class="main-area">
        <div class="prompt-card" style="max-width: 740px; margin: 2rem auto; text-align: center; padding: 2.5rem 2.25rem;">
            <?php if ($isDroppedDown): ?>
                <div class="eyebrow">Level Adjustment</div>
                <h1 style="margin: 0.25rem 0 0.75rem; font-size: 2rem; font-weight: 800; letter-spacing: -0.03em;">Move down to <?= e($level) ?>?</h1>
                <p class="page-sub" style="margin-bottom: 1.75rem; max-width: 54ch; margin-left: auto; margin-right: auto;">
                    After 3 incorrect answers in a row at <?= e($droppedFromLevel) ?>, your level stepped down to <?= e($level) ?>, which you&rsquo;ve already completed.
                    You can try <?= e($level) ?> again for extra practice, or stay on <?= e($droppedFromLevel) ?>.
                </p>
            <?php else: ?>
                <div class="eyebrow">Level Complete</div>
                <h1 style="margin: 0.25rem 0 0.75rem; font-size: 2rem; font-weight: 800; letter-spacing: -0.03em;">You&rsquo;ve finished this level</h1>
                <p class="page-sub" style="margin-bottom: 1.75rem; max-width: 52ch; margin-left: auto; margin-right: auto;">
                    You have answered every available question in <?= e($conceptName) ?> at the <?= e($level) ?> level<?= $nextLevel !== null ? ' without reaching a 3-in-a-row streak yet' : '' ?>.
                    Choose what you&rsquo;d like to do next &ndash; mistakes are part of learning.
                </p>
            <?php endif; ?>

            <div style="display:flex; gap:0.85rem; justify-content:center; flex-wrap:wrap;">
                <?php if ($concept): ?>
                    <form method="post" action="endpoint.php" style="margin:0;">
                        <input type="hidden" name="action" value="retry">
                        <input type="hidden" name="concept" value="<?= e((string) $concept['slug']) ?>">
                        <input type="hidden" name="level" value="<?= e($level) ?>">
                        <button type="submit" class="btn-forest btn-forest-sm">
                            <?= $isDroppedDown ? 'Try ' . e($level) : 'Retry ' . e($level) ?>
                        </button>
                    </form>

                    <?php if ($isDroppedDown): ?>
                        <a class="btn-forest btn-forest-sm" href="question.php?concept=<?= urlencode((string) $concept['slug']) ?>&amp;level=<?= urlencode($droppedFromLevel) ?>">
                            <span>Stay on <?= e($droppedFromLevel) ?></span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    <?php elseif ($nextLevel !== null): ?>
                        <a class="btn-forest btn-forest-sm" href="question.php?concept=<?= urlencode((string) $concept['slug']) ?>&amp;level=<?= urlencode($nextLevel) ?>">
                            <span>Go to <?= e($nextLevel) ?></span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    <?php endif; ?>

                    <?php if ($attemptCount > 0): ?>
                        <a class="btn-outline-sm" href="feedback.php?review=1&amp;concept=<?= urlencode((string) $concept['slug']) ?>&amp;level=<?= urlencode($level) ?>">Review my feedback</a>
                    <?php endif; ?>
                <?php endif; ?>

                <a class="btn-outline-sm" href="dashboard.php">Back to dashboard</a>
            </div>
        </div>
    </main>
</div>

<?php render_page_close(); ?>
