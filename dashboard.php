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
        cp.incorrect_streak,
        (
            SELECT COUNT(DISTINCT aa.question_id)
            FROM answer_attempts aa
            WHERE aa.user_id = :user_id_sub AND aa.concept_id = c.id
        ) AS cleared_count,
        (
            SELECT COUNT(*)
            FROM questions q
            WHERE q.concept_id = c.id
        ) AS total_count
    FROM concepts c
    INNER JOIN concept_progress cp
        ON cp.concept_id = c.id AND cp.user_id = :user_id
    ORDER BY c.sort_order ASC, c.id ASC
");
$stmt->execute([
    ':user_id'     => $userId,
    ':user_id_sub' => $userId,
]);
$concepts = $stmt->fetchAll();

$featured = $concepts[0] ?? null;
$featuredLevel = $featured ? (string) $featured['current_level'] : 'Recall';
$featuredIdx = level_index($featuredLevel);

render_page_open('CodeConcepts | Dashboard', true, 'dashboard');
?>

<div class="app-shell">
    <?php render_app_sidebar($pdo, $userId, ''); ?>

    <main class="main-area">
        <div class="page-header">
            <div class="eyebrow">Your Dashboard</div>
            <h1>Welcome back, <?= e(current_username()) ?></h1>
            <p class="page-sub">A little practice goes a long way. Choose where you&rsquo;d like to begin.</p>
        </div>

        <?php if ($featured): ?>
            <div class="dash-top-grid">
                <section class="resume-banner" aria-label="Continue practice">
                    <div>
                        <div class="eyebrow">Pick Up Where You Left Off</div>
                        <h2><?= e((string) $featured['name']) ?> &ndash; <?= e($featuredLevel) ?></h2>
                        <p><?= e((string) $featured['description']) ?></p>
                        <a class="btn-forest btn-forest-sm" href="question.php?concept=<?= urlencode((string) $featured['slug']) ?>">
                            Continue practice &rarr;
                        </a>
                    </div>
                    <div class="snippet-box">
                        <div class="snippet-lang">Python</div>
                        <pre class="snippet-lines">1  score = 10
2  score = score + 5
3  print(score)</pre>
                    </div>
                </section>

                <section class="path-card" aria-label="Your path through <?= e((string) $featured['name']) ?>">
                    <h3>Your path through <?= e((string) $featured['name']) ?></h3>
                    <div class="path-step">
                        <span class="step-badge <?= $featuredIdx > 0 ? 'done' : 'current' ?>"><?= $featuredIdx > 0 ? '&#10003;' : '1' ?></span>
                        <div>
                            <strong>Recall</strong><br>
                            <span class="field-hint"><?= $featuredIdx > 0 ? 'Cleared' : 'Active level' ?></span>
                        </div>
                    </div>
                    <div class="path-step">
                        <span class="step-badge <?= $featuredIdx === 1 ? 'current' : ($featuredIdx > 1 ? 'done' : 'upcoming') ?>"><?= $featuredIdx > 1 ? '&#10003;' : '2' ?></span>
                        <div>
                            <strong>Apply</strong><br>
                            <span class="field-hint"><?= $featuredIdx === 1 ? 'Active level' : ($featuredIdx > 1 ? 'Cleared' : 'Next up') ?></span>
                        </div>
                    </div>
                    <div class="path-step">
                        <span class="step-badge <?= $featuredIdx === 2 ? 'current' : 'upcoming' ?>">3</span>
                        <div>
                            <strong>Debug</strong><br>
                            <span class="field-hint"><?= $featuredIdx === 2 ? 'Active level' : 'Ready when you are' ?></span>
                        </div>
                    </div>
                </section>
            </div>
        <?php endif; ?>

        <h2 class="section-heading">Your concepts</h2>
        <p class="section-sub">Two concepts. Three ways to practise: Recall, Apply and Debug.</p>

        <div class="concepts-two-col">
            <?php foreach ($concepts as $c): ?>
                <?php
                $cleared = (int) $c['cleared_count'];
                $total = max(1, (int) $c['total_count']);
                $pct = min(100, (int) round(($cleared / $total) * 100));
                $started = ($cleared > 0 || (int) $c['correct_streak'] > 0 || (int) $c['incorrect_streak'] > 0 || (string) $c['current_level'] !== 'Recall');
                ?>
                <section class="concept-panel">
                    <div class="concept-panel-top">
                        <h3><?= e((string) $c['name']) ?></h3>
                        <span class="status-tag <?= $started ? 'in-progress' : 'not-started' ?>">
                            <?= $started ? 'In progress' : 'Not started' ?>
                        </span>
                    </div>
                    <p><?= e((string) $c['description']) ?></p>

                    <div class="cleared-meta"><?= $cleared ?> of <?= (int) $c['total_count'] ?> questions cleared</div>
                    <div class="progress-track">
                        <div class="progress-fill" style="width: <?= $pct ?>%"></div>
                    </div>

                    <a class="btn-outline-sm" href="question.php?concept=<?= urlencode((string) $c['slug']) ?>">
                        <?= $started ? 'Explore levels' : 'Start with ' . e((string) $c['current_level']) ?> &rarr;
                    </a>
                </section>
            <?php endforeach; ?>
        </div>

        <div class="dash-bottom-note">
            &#9432; Clear rules, helpful explanations. You can revisit any level, whenever you like.
        </div>
    </main>
</div>

<?php render_page_close(); ?>