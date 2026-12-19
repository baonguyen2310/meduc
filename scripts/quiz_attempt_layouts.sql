CREATE TABLE IF NOT EXISTS quiz_attempt_versions (
    quiz_id INT NOT NULL,
    revision CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    quiz LONGTEXT NOT NULL,
    PRIMARY KEY (quiz_id, revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quiz_attempt_layouts (
    quiz_answer_id INT NOT NULL,
    layout LONGTEXT NOT NULL,
    PRIMARY KEY (quiz_answer_id),
    CONSTRAINT fk_quiz_attempt_layout_answer FOREIGN KEY (quiz_answer_id) REFERENCES quizs_answer(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
