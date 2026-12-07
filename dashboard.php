<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pathway.php';

$userId = require_login();
$pdo = get_db();
ensure_user_progress_initialized($pdo, $userId);

$stmt = $pdo->prepare("
    SELECT
        c.id AS concept_id,
        c.slug,
        c.name,
        c.description,
        cp.current_level,
        cp.correct_streak,
        cp.incorrect_streak
    FROM concepts c
    INNER JOIN concept_progress cp
        ON cp.concept_id = c.id AND cp.user_id = :user_id
    ORDER BY c.sort_order ASC, c.id ASC
");
$stmt->execute([':user_id' => $userId]);
$concepts = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Codebridge</title>
    <link rel="stylesheet" href="login.css">
</head>
<body>
    <?php render_header(true, 'dashboard'); ?>

    <div class="container">
        <div class="page">
            <h1>Welcome back, <?= e(current_username()) ?></h1>
            <div class="muted-text">Pick a concept to start or resume. Your level is saved for each one.</div>

            <div class="concept-grid">
                <?php foreach ($concepts as $concept): ?>
                    <?php
                    $level = (string) $concept['current_level'];
                    $headingId = e((string) $concept['slug']) . '-h';
                    ?>
                    <section class="card" aria-labelledby="<?= $headingId ?>">
                        <h2 id="<?= $headingId ?>"><?= e((string) $concept['name']) ?></h2>
                        <p><?= e((string) $concept['description']) ?></p>
                        <p>Current level: <span class="level-badge <?= e(level_badge_class($level)) ?>"><?= e($level) ?></span></p>
                        <ol class="level-steps" aria-label="Level pathway">
                            <li class="<?= step_done($level, 'Recall') ? 'done' : '' ?>">Recall</li>
                            <li class="<?= step_done($level, 'Apply') ? 'done' : '' ?>">Apply</li>
                            <li class="<?= step_done($level, 'Debug') ? 'done' : '' ?>">Debug</li>
                        </ol>
                        <div class="progress-summary">
                            Streak: <?= (int) $concept['correct_streak'] ?> right / <?= (int) $concept['incorrect_streak'] ?> wrong in a row.
                        </div>
                        <a class="btn" href="question.php?concept=<?= urlencode((string) $concept['slug']) ?>">
                            Resume <?= e((string) $concept['name']) ?>
                        </a>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php render_footer(); ?>
</body>
</html>
