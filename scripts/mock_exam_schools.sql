CREATE TABLE IF NOT EXISTS customer_mock_exam_preferences (
    customer_id INT NOT NULL PRIMARY KEY,
    school_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL
) ENGINE=InnoDB;
