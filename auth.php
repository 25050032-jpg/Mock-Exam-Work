<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function current_username(): string
{
    return isset($_SESSION['username']) ? (string) $_SESSION['username'] : 'student';
}

function require_login(): int
{
    $userId = current_user_id();
    if ($userId === null) {
        header('Location: login.php');
        exit;
    }
    return $userId;
}

function ensure_user_progress_initialized(PDO $pdo, int $userId): void
{
    $sql = "
        INSERT IGNORE INTO concept_progress (user_id, concept_id, current_level, correct_streak, incorrect_streak, streak_reset_at)
        SELECT :user_id, c.id, 'Recall', 0, 0, NOW()
        FROM concepts c
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $userId]);
}

function render_header(bool $authenticated, string $activePage = ''): void
{
    ?>
    <header>
        <div class="header-container">
            <a class="logo-group" href="<?= $authenticated ? 'dashboard.php' : 'login.php' ?>">
                <div class="logo">{<span>}</span></div>
                <div class="logo-text">Codebridge</div>
            </a>
            <?php if ($authenticated): ?>
                <nav aria-label="Main">
                    <a href="dashboard.php"<?= $activePage === 'dashboard' ? ' aria-current="page"' : '' ?>>Dashboard</a>
                    <a href="logout.php">Log out</a>
                </nav>
            <?php else: ?>
                <div class="muted-header">Your bridge to text programming</div>
                <div class="help">Need help?</div>
            <?php endif; ?>
        </div>
    </header>
    <?php
}

function render_footer(): void
{
    ?>
    <footer>
        <p>&copy; 2026 Codebridge (CodeConcepts). All rights reserved. | <a href="login.php?tab=signup#privacy">Privacy notice</a></p>
    </footer>
    <?php
}
