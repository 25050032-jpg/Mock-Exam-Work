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

$levelStats = [];
if ($featured) {
    $lvlStmt = $pdo->prepare("
        SELECT
            q.difficulty,
            COUNT(DISTINCT q.id) AS total_q,
            COUNT(DISTINCT aa.question_id) AS cleared_q
        FROM questions q
        LEFT JOIN answer_attempts aa
            ON aa.question_id = q.id AND aa.user_id = :user_id
        WHERE q.concept_id = :concept_id
        GROUP BY q.difficulty
    ");
    $lvlStmt->execute([
        ':user_id'    => $userId,
        ':concept_id' => (int) $featured['concept_id'],
    ]);
    foreach ($lvlStmt->fetchAll() as $row) {
        $levelStats[(string) $row['difficulty']] = [
            'cleared' => (int) $row['cleared_q'],
            'total'   => (int) $row['total_q'],
        ];
    }
}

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
                    <div class="resume-copy">
                        <div class="eyebrow">Pick Up Where You Left Off</div>
                        <h2><?= e((string) $featured['name']) ?> &middot; <?= e($featuredLevel) ?></h2>
                        <p><?= e((string) $featured['description']) ?></p>
                        <a class="btn-forest btn-forest-sm" href="question.php?concept=<?= urlencode((string) $featured['slug']) ?>">
                            <span>Continue practice</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    </div>
                    <div class="snippet-box">
                        <div class="snippet-head">Python</div>
                        <pre class="snippet-lines"><span class="snip-row"><span class="snip-num">1</span><code>score = <span class="tok-num">10</span></code></span>
<span class="snip-row"><span class="snip-num">2</span><code>score = score <span class="tok-op">+</span> <span class="tok-num">5</span></code></span>
<span class="snip-row"><span class="snip-num">3</span><code><span class="tok-fn">print</span>(score)</code></span></pre>
                    </div>
                </section>

                <section class="path-card" aria-label="Your path through <?= e((string) $featured['name']) ?>">
                    <h3>Your path through <?= e((string) $featured['name']) ?></h3>
                    <div class="path-steps">
                        <?php foreach (LEVELS as $idx => $lvlName): ?>
                            <?php
                            $st = $levelStats[$lvlName] ?? ['cleared' => 0, 'total' => 0];
                            $isDone = $idx < $featuredIdx || ($st['total'] > 0 && $st['cleared'] >= $st['total']);
                            $isCurrent = ($idx === $featuredIdx);
                            $badgeClass = $isCurrent ? 'current' : ($isDone ? 'done' : 'upcoming');
                            if ($st['cleared'] > 0 || $isDone || $isCurrent) {
                                $subLabel = $st['total'] > 0
                                    ? ($st['cleared'] . ' of ' . $st['total'] . ' cleared')
                                    : ($isCurrent ? 'Active level' : 'Cleared');
                            } else {
                                $subLabel = 'Ready when you are';
                            }
                            ?>
                            <div class="path-step">
                                <span class="step-badge <?= $badgeClass ?>" aria-hidden="true">
                                    <?php if ($isDone && !$isCurrent): ?>
                                        &#10003;
                                    <?php elseif ($isCurrent): ?>
                                        &rsaquo;
                                    <?php else: ?>
                                        <?= $idx + 1 ?>
                                    <?php endif; ?>
                                </span>
                                <div class="path-step-text">
                                    <strong class="<?= $isCurrent ? 'is-active' : '' ?>"><?= e($lvlName) ?></strong>
                                    <span class="field-hint"><?= e($subLabel) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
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
                        <div class="concept-title-wrap">
                            <span class="concept-icon-chip"><?= concept_icon_svg((string) $c['slug']) ?></span>
                            <h3><?= e((string) $c['name']) ?></h3>
                        </div>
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
                        <span><?= $started ? 'Explore levels' : 'Start with ' . e((string) $c['current_level']) ?></span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </section>
            <?php endforeach; ?>
        </div>

        <div class="dash-bottom-note">
            <span class="info-circle" aria-hidden="true">i</span>
            <span>Clear rules, helpful explanations. You can revisit any level, whenever you like.</span>
        </div>
    </main>
</div>

<?php render_page_close(); ?>