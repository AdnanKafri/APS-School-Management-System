CREATE TABLE notifications (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    body LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    type INT NULL,
    user_id INT NULL,
    student_id INT NULL,
    room_id INT NULL,
    view INT NULL DEFAULT 0,
    term_id INT NULL,
    lesson_id INT NULL,
    lecture_id INT NULL,
    teacher_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT '0000-00-00 00:00:00'
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
