<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pathway.php';

$userId = require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$token = (string) ($_POST['attempt_token'] ?? '');
$questionId = filter_input(INPUT_POST, 'question_id', FILTER_VALIDATE_INT);
$optionId = filter_input(INPUT_POST, 'option_id', FILTER_VALIDATE_INT);

$pending = $_SESSION['pending_attempt'] ?? null;

// Reject missing/mismatched token or duplicate submission
if (
    !is_array($pending) ||
    $token === '' ||
    !hash_equals((string) ($pending['token'] ?? ''), $token) ||
    !$questionId ||
    (int) $pending['question_id'] !== (int) $questionId
) {
    if (!empty($_SESSION['last_feedback_attempt_id'])) {
        header('Location: feedback.php?attempt_id=' . (int) $_SESSION['last_feedback_attempt_id']);
        exit;
    }
    header('Location: dashboard.php');
    exit;
}

function slugFromConcept(int $questionId): string
{
    $stmt = get_db()->prepare("
        SELECT c.slug
        FROM questions q
        INNER JOIN concepts c ON c.id = q.concept_id
        WHERE q.id = :qid
        LIMIT 1
    ");
    $stmt->execute([':qid' => $questionId]);
    $row = $stmt->fetch();
    return $row ? (string) $row['slug'] : 'variables';
}

if (!$optionId) {
    header('Location: question.php?concept=' . urlencode(slugFromConcept((int) $questionId)) . '&error=missing_option');
    exit;
}

$pdo = get_db();

try {
    $pdo->beginTransaction();

    // Ensure option belongs to the submitted question
    $optStmt = $pdo->prepare("
        SELECT
            ao.id,
            ao.question_id,
            ao.option_text,
            ao.is_correct,
            ao.explanation,
            mh.title AS hint_title,
            mh.hint_text,
            q.concept_id,
            q.difficulty,
            c.slug AS concept_slug
        FROM answer_options ao
        INNER JOIN questions q ON q.id = ao.question_id
        INNER JOIN concepts c ON c.id = q.concept_id
        LEFT JOIN misconception_hints mh ON mh.id = ao.hint_id
        WHERE ao.id = :option_id AND ao.question_id = :question_id
        LIMIT 1
    ");
    $optStmt->execute([
        ':option_id'   => $optionId,
        ':question_id' => $questionId,
    ]);
    $option = $optStmt->fetch();

    if (!$option) {
        $pdo->rollBack();
        header('Location: dashboard.php');
        exit;
    }

    $conceptId = (int) $option['concept_id'];
    $isCorrect = ((int) $option['is_correct'] === 1);

    // Prevent answering the same question twice for this user
    $dupStmt = $pdo->prepare("
        SELECT id FROM answer_attempts
        WHERE user_id = :user_id AND question_id = :question_id
        LIMIT 1
    ");
    $dupStmt->execute([
        ':user_id'     => $userId,
        ':question_id' => $questionId,
    ]);
    if ($dupStmt->fetch()) {
        $pdo->rollBack();
        unset($_SESSION['pending_attempt']);
        header('Location: question.php?concept=' . urlencode((string) $option['concept_slug']));
        exit;
    }

    // Lock current progress row
    $progStmt = $pdo->prepare("
        SELECT current_level, correct_streak, incorrect_streak, streak_reset_at
        FROM concept_progress
        WHERE user_id = :user_id AND concept_id = :concept_id
        FOR UPDATE
    ");
    $progStmt->execute([
        ':user_id'    => $userId,
        ':concept_id' => $conceptId,
    ]);
    $progress = $progStmt->fetch();

    if (!$progress) {
        ensure_user_progress_initialized($pdo, $userId);
        $progStmt->execute([
            ':user_id'    => $userId,
            ':concept_id' => $conceptId,
        ]);
        $progress = $progStmt->fetch();
    }

    $currentLevel = (string) $progress['current_level'];
    $correctStreak = (int) $progress['correct_streak'];
    $incorrectStreak = (int) $progress['incorrect_streak'];
    $resetAt = $progress['streak_reset_at'] ? (string) $progress['streak_reset_at'] : '1970-01-01 00:00:00';

    if ($isCorrect) {
        $correctStreak++;
        $incorrectStreak = 0;
    } else {
        $incorrectStreak++;
        $correctStreak = 0;
    }

    $newLevel = $currentLevel;
    $newResetAt = $resetAt;

    if ($correctStreak >= 3) {
        $idx = level_index($currentLevel);
        if ($idx < count(LEVELS) - 1) {
            $newLevel = LEVELS[$idx + 1];
        }
        $correctStreak = 0;
        $incorrectStreak = 0;
        $newResetAt = date('Y-m-d H:i:s');
    } elseif ($incorrectStreak >= 3) {
        $idx = level_index($currentLevel);
        if ($idx > 0) {
            $newLevel = LEVELS[$idx - 1];
        }
        $correctStreak = 0;
        $incorrectStreak = 0;
        $newResetAt = date('Y-m-d H:i:s');
    }

    $insertAttempt = $pdo->prepare("
        INSERT INTO answer_attempts (
            user_id,
            question_id,
            concept_id,
            difficulty,
            selected_option_id,
            is_correct,
            level_after,
            correct_streak_after,
            incorrect_streak_after,
            answered_at
        ) VALUES (
            :user_id,
            :question_id,
            :concept_id,
            :difficulty,
            :option_id,
            :is_correct,
            :level_after,
            :correct_after,
            :incorrect_after,
            NOW()
        )
    ");
    $insertAttempt->execute([
        ':user_id'         => $userId,
        ':question_id'     => $questionId,
        ':concept_id'      => $conceptId,
        ':difficulty'      => (string) $option['difficulty'],
        ':option_id'       => $optionId,
        ':is_correct'      => $isCorrect ? 1 : 0,
        ':level_after'     => $newLevel,
        ':correct_after'   => $correctStreak,
        ':incorrect_after' => $incorrectStreak,
    ]);
    $attemptId = (int) $pdo->lastInsertId();

    $updateProg = $pdo->prepare("
        UPDATE concept_progress
        SET current_level = :level,
            correct_streak = :correct_streak,
            incorrect_streak = :incorrect_streak,
            streak_reset_at = :reset_at
        WHERE user_id = :user_id AND concept_id = :concept_id
    ");
    $updateProg->execute([
        ':level'            => $newLevel,
        ':correct_streak'   => $correctStreak,
        ':incorrect_streak' => $incorrectStreak,
        ':reset_at'         => $newResetAt,
        ':user_id'          => $userId,
        ':concept_id'       => $conceptId,
    ]);

    $pdo->commit();

    unset($_SESSION['pending_attempt']);
    $_SESSION['last_feedback_attempt_id'] = $attemptId;

    header('Location: feedback.php?attempt_id=' . $attemptId);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header('Location: question.php?concept=' . urlencode(slugFromConcept((int) $questionId)));
    exit;
}
