CREATE TABLE IF NOT EXISTS subject_recommendations (
    subject_id INT UNSIGNED NOT NULL,
    kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    item_id INT NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (subject_id, kind, item_id),
    CONSTRAINT fk_recommendation_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;
