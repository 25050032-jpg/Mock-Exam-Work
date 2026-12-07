<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (current_user_id() !== null) {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$activeTab = (($_POST['action'] ?? $_GET['tab'] ?? 'login') === 'signup') ? 'signup' : 'login';
$postedUsername = trim((string) ($_POST['username'] ?? ''));
$postedEmail = trim((string) ($_POST['email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'login');

    if ($action === 'signup') {
        $activeTab = 'signup';
        $username = $postedUsername;
        $email = $postedEmail;
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || !preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
            $errors[] = 'Username must be 3–30 characters using letters, numbers, or underscores.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }

        if ($errors === []) {
            try {
                $pdo = get_db();
                $check = $pdo->prepare('SELECT id FROM users WHERE username = :u OR email = :e LIMIT 1');
                $check->execute([':u' => $username, ':e' => $email]);

                if ($check->fetch()) {
                    $errors[] = 'That username or email is already registered.';
                } else {
                    $pdo->beginTransaction();
                    $insert = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash) VALUES (:u, :e, :h)'
                    );
                    $insert->execute([
                        ':u' => $username,
                        ':e' => $email,
                        ':h' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $newUserId = (int) $pdo->lastInsertId();
                    ensure_user_progress_initialized($pdo, $newUserId);
                    $pdo->commit();

                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $newUserId;
                    $_SESSION['username'] = $username;

                    header('Location: dashboard.php');
                    exit;
                }
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Unable to create your account right now. Please try again.';
            }
        }
    } else {
        $activeTab = 'login';
        $identifier = $postedUsername;
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            $errors[] = 'Please enter both your username and password.';
        } else {
            try {
                $pdo = get_db();
                $stmt = $pdo->prepare(
                    'SELECT id, username, password_hash FROM users WHERE username = :ident OR email = :ident LIMIT 1'
                );
                $stmt->execute([':ident' => $identifier]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, (string) $user['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['username'] = (string) $user['username'];
                    ensure_user_progress_initialized($pdo, (int) $user['id']);

                    header('Location: dashboard.php');
                    exit;
                }

                $errors[] = 'Invalid username or password.';
            } catch (Throwable $e) {
                $errors[] = 'Unable to sign in right now. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log in | Codebridge</title>
    <link rel="stylesheet" href="login.css">
</head>
<body>
    <?php render_header(false); ?>

    <div class="container">
        <div class="title-text">
            <h6>SMALL STEPS, REAL CODE</h6>
            <div class="bold">Your next chapter starts here.</div>
            <div class="muted-text">Build your Python skills, one question at a time</div>
        </div>

        <main>
            <div class="input-card">
                <div class="button-container">
                    <button type="button" id="login-tab" class="toggle-btn<?= $activeTab === 'login' ? ' active' : '' ?>" onclick="showTab('login')">Log in</button>
                    <button type="button" id="signup-tab" class="toggle-btn<?= $activeTab === 'signup' ? ' active' : '' ?>" onclick="showTab('signup')">Sign up</button>
                </div>

                <?php if ($errors !== []): ?>
                    <div class="form-error" role="alert">
                        <?php foreach ($errors as $err): ?>
                            <div><?= e($err) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div id="login-card" class="auth-card<?= $activeTab === 'login' ? ' active' : '' ?>">
                    <form action="login.php" method="post" class="login-form">
                        <input type="hidden" name="action" value="login">
                        <label for="login-username">Username</label>
                        <input type="text" id="login-username" name="username" value="<?= $activeTab === 'login' ? e($postedUsername) : '' ?>" placeholder="Enter your username" autocomplete="username" required>

                        <label for="login-password">Password</label>
                        <input type="password" id="login-password" name="password" placeholder="Enter your password" autocomplete="current-password" required>

                        <button type="submit">Log in</button>
                    </form>
                </div>

                <div id="signup-card" class="auth-card<?= $activeTab === 'signup' ? ' active' : '' ?>">
                    <form action="login.php" method="post" class="signup-form">
                        <input type="hidden" name="action" value="signup">
                        <label for="signup-username">Username</label>
                        <input type="text" id="signup-username" name="username" value="<?= $activeTab === 'signup' ? e($postedUsername) : '' ?>" placeholder="Choose a username" autocomplete="username" required>

                        <label for="signup-email">Email</label>
                        <input type="email" id="signup-email" name="email" value="<?= $activeTab === 'signup' ? e($postedEmail) : '' ?>" placeholder="Enter your email" autocomplete="email" required>

                        <label for="signup-password">Password</label>
                        <input type="password" id="signup-password" name="password" placeholder="Create a password (8+ chars)" autocomplete="new-password" required>

                        <p class="privacy-notice" id="privacy">We only store your username, email and a scrambled (hashed) version of your password, plus your answers so we can save your progress. Your progress is private and is never shown to other users. You can ask for your data to be deleted at any time.</p>

                        <button type="submit">Sign up</button>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script>
        function showTab(name) {
            ['login', 'signup'].forEach(function (t) {
                document.getElementById(t + '-card').classList.toggle('active', t === name);
                document.getElementById(t + '-tab').classList.toggle('active', t === name);
            });
        }
    </script>

    <?php render_footer(); ?>
</body>
</html>
