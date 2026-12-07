CREATE DATABASE IF NOT EXISTS codebridge
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE codebridge;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE concepts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    language VARCHAR(30) NOT NULL DEFAULT 'Python',
    slug VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE misconception_hints (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    title VARCHAR(120) NOT NULL,
    hint_text TEXT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE questions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    concept_id INT UNSIGNED NOT NULL,
    difficulty ENUM('Recall', 'Apply', 'Debug') NOT NULL,
    prompt TEXT NOT NULL,
    code_snippet TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT fk_questions_concept
        FOREIGN KEY (concept_id) REFERENCES concepts(id)
        ON DELETE CASCADE,
    INDEX idx_questions_concept_level (concept_id, difficulty)
) ENGINE=InnoDB;

CREATE TABLE answer_options (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id INT UNSIGNED NOT NULL,
    option_text VARCHAR(255) NOT NULL,
    is_correct TINYINT(1) NOT NULL DEFAULT 0,
    explanation TEXT NULL,
    hint_id INT UNSIGNED NULL,
    CONSTRAINT fk_options_question
        FOREIGN KEY (question_id) REFERENCES questions(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_options_hint
        FOREIGN KEY (hint_id) REFERENCES misconception_hints(id)
        ON DELETE SET NULL,
    INDEX idx_options_question (question_id)
) ENGINE=InnoDB;

CREATE TABLE concept_progress (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    concept_id INT UNSIGNED NOT NULL,
    current_level ENUM('Recall', 'Apply', 'Debug') NOT NULL DEFAULT 'Recall',
    correct_streak TINYINT UNSIGNED NOT NULL DEFAULT 0,
    incorrect_streak TINYINT UNSIGNED NOT NULL DEFAULT 0,
    streak_reset_at DATETIME NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_progress_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_progress_concept
        FOREIGN KEY (concept_id) REFERENCES concepts(id)
        ON DELETE CASCADE,
    UNIQUE KEY uq_user_concept (user_id, concept_id)
) ENGINE=InnoDB;

CREATE TABLE answer_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    question_id INT UNSIGNED NOT NULL,
    concept_id INT UNSIGNED NOT NULL,
    difficulty ENUM('Recall', 'Apply', 'Debug') NOT NULL,
    selected_option_id INT UNSIGNED NOT NULL,
    is_correct TINYINT(1) NOT NULL,
    level_after ENUM('Recall', 'Apply', 'Debug') NOT NULL,
    correct_streak_after TINYINT UNSIGNED NOT NULL,
    incorrect_streak_after TINYINT UNSIGNED NOT NULL,
    answered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_attempts_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_attempts_question
        FOREIGN KEY (question_id) REFERENCES questions(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_attempts_concept
        FOREIGN KEY (concept_id) REFERENCES concepts(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_attempts_option
        FOREIGN KEY (selected_option_id) REFERENCES answer_options(id)
        ON DELETE CASCADE,
    INDEX idx_attempts_user_question (user_id, question_id),
    INDEX idx_attempts_user_concept_time (user_id, concept_id, answered_at)
) ENGINE=InnoDB;

-- Seed concepts
INSERT INTO concepts (language, slug, name, description, sort_order) VALUES
('Python', 'variables', 'Variables', 'Storing values with names in Python.', 1),
('Python', 'selection', 'Selection', 'Making decisions with if, elif and else.', 2);

-- Seed reusable misconception hints
INSERT INTO misconception_hints (code, title, hint_text) VALUES
('EQ_VS_ASSIGN', 'Comparison vs. Assignment', 'In Python, = assigns a value to a variable name, whereas == checks whether two values are equal.'),
('ORDER_OF_ASSIGN', 'Assignment Direction', 'Variable assignment always places the variable name on the left of = and the value or expression on the right.'),
('COLON_SYNTAX', 'Missing Colon', 'Compound statements like if, elif, and else require a colon (:) at the end of the header line.'),
('INDENTATION', 'Block Indentation', 'Python uses consistent indentation (typically 4 spaces) to group statements inside a conditional block.');

-- Seed sample questions
INSERT INTO questions (id, concept_id, difficulty, prompt, code_snippet, sort_order) VALUES
(1, 1, 'Apply', 'Which line creates a variable called score holding the value 10?', NULL, 1),
(2, 1, 'Recall', 'What does a variable allow a program to do?', NULL, 1),
(3, 1, 'Debug', 'Why does this snippet raise a NameError?', "print(total)\ntotal = 25", 1),
(4, 2, 'Recall', 'Which keyword checks an additional condition when the first if condition is False?', NULL, 1),
(5, 2, 'Apply', 'Which snippet prints "Pass" when mark is 50 or above?', NULL, 1),
(6, 2, 'Debug', 'What is wrong with this conditional statement?', "if age >= 13\n    print(\"Eligible\")", 1);

-- Seed options for Question 1
INSERT INTO answer_options (id, question_id, option_text, is_correct, explanation, hint_id) VALUES
(1, 1, 'score == 10', 0, 'The double equals sign (==) compares two values rather than storing one. To assign a value to a name, use a single equals sign.', 1),
(2, 1, '10 = score', 0, 'The value has to go on the right of the equals sign and the variable name on the left.', 2),
(3, 1, 'score = 10', 1, 'score = 10 stores the integer 10 inside the variable named score.', NULL),
(4, 1, 'score : 10', 0, 'A colon is not used to assign a value to a variable in Python.', NULL);

-- Seed options for remaining sample questions
INSERT INTO answer_options (question_id, option_text, is_correct, explanation, hint_id) VALUES
(2, 'Store data under a name so it can be reused later', 1, 'Variables label data in memory so your code can read or update it later.', NULL),
(2, 'Permanently save files to the hard drive', 0, 'Variables hold data in memory while the program runs rather than creating files on disk.', NULL),
(2, 'Repeat a block of code ten times', 0, 'Repeating code uses loops such as for or while, not variables.', NULL),
(2, 'Convert text into machine code', 0, 'Translating source code is handled by an interpreter or compiler.', NULL),

(3, 'total is printed before it is assigned a value', 1, 'Python executes top-to-bottom, so total must be assigned before print(total) runs.', 2),
(3, '25 needs quotation marks around it', 0, '25 is an integer; numbers do not need quotes unless you want text.', NULL),
(3, 'print cannot display numbers', 0, 'print() can output numbers, strings, and other values.', NULL),
(3, 'Variables cannot be named total', 0, 'total is a valid identifier name in Python.', NULL),

(4, 'elif', 1, 'elif (short for else if) tests another condition when earlier conditions are False.', NULL),
(4, 'then', 0, 'Python does not use a then keyword after if conditions.', 3),
(4, 'otherwise', 0, 'Python uses else or elif rather than otherwise.', NULL),
(4, 'case', 0, 'Standard conditional branching in Python uses if, elif, and else.', NULL),

(5, 'if mark >= 50:\n    print("Pass")', 1, 'mark >= 50 checks for 50 or more and indents the print statement under the colon.', NULL),
(5, 'if mark >= 50\nprint("Pass")', 0, NULL, 3),
(5, 'if mark > 50:\nprint("Pass")', 0, NULL, 4),
(5, 'if mark == 50:\n    print("Pass")', 0, '== 50 would miss marks above 50, such as 75.', 1),

(6, 'Missing a colon (:) at the end of the if line', 1, NULL, 3),
(6, 'print should be before if', 0, 'The condition must be checked before deciding whether to run the body.', NULL),
(6, '>= is not a valid operator', 0, '>= is a valid greater-than-or-equal-to comparison operator in Python.', 1),
(6, '13 must be in quotes', 0, 'age is being compared numerically, so 13 should stay an integer.', NULL);
