-- Hostel Complaint Management — MySQL schema + demo data
-- Import with:  mysql -u root -p < schema.sql

CREATE DATABASE IF NOT EXISTS hostel_complaints CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hostel_complaints;

DROP TABLE IF EXISTS complaint_updates;
DROP TABLE IF EXISTS complaints;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(150) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    role        ENUM('resident','staff','admin') NOT NULL DEFAULT 'resident',
    room_no     VARCHAR(20)  NULL,
    phone       VARCHAR(30)  NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categories (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug  VARCHAR(30) NOT NULL UNIQUE,
    name  VARCHAR(50) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE complaints (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_no    VARCHAR(20)  NOT NULL UNIQUE,
    resident_id  INT UNSIGNED NOT NULL,
    category_id  INT UNSIGNED NOT NULL,
    title        VARCHAR(150) NOT NULL,
    description  TEXT         NOT NULL,
    room_no      VARCHAR(20)  NOT NULL,
    priority     ENUM('Low','Medium','High') NOT NULL DEFAULT 'Medium',
    status       ENUM('Pending','In Progress','Resolved') NOT NULL DEFAULT 'Pending',
    assigned_to  INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NOT NULL,
    resolved_at  DATETIME NULL,
    CONSTRAINT fk_c_resident FOREIGN KEY (resident_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_c_category FOREIGN KEY (category_id) REFERENCES categories(id),
    CONSTRAINT fk_c_staff    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_resident (resident_id),
    INDEX idx_assigned (assigned_to)
) ENGINE=InnoDB;

-- Every status change, assignment and comment is logged here (complaint history)
CREATE TABLE complaint_updates (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    complaint_id  INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    old_status    VARCHAR(20) NULL,
    new_status    VARCHAR(20) NULL,
    note          TEXT NULL,
    created_at    DATETIME NOT NULL,
    CONSTRAINT fk_u_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    CONSTRAINT fk_u_user      FOREIGN KEY (user_id)      REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_complaint (complaint_id)
) ENGINE=InnoDB;

-- ---------- Seed data ----------
INSERT INTO categories (slug, name) VALUES
 ('water','Water'), ('wifi','Wi-Fi'), ('electricity','Electricity'),
 ('plumbing','Plumbing'), ('cleaning','Cleaning'), ('furniture','Furniture'), ('other','Other');

-- All demo accounts use the password:  password123
INSERT INTO users (name, email, password, role, room_no, phone) VALUES
 ('Admin Warden',  'admin@hostel.test',    '$2y$10$ZbDpNHEYFuuleZhtof4RnOL3Dymo8JmxEbg6RVYoYjM8UiErGFvRG', 'admin',    NULL,   '0300-0000001'),
 ('Bilal (Maintenance)', 'staff@hostel.test', '$2y$10$ZbDpNHEYFuuleZhtof4RnOL3Dymo8JmxEbg6RVYoYjM8UiErGFvRG', 'staff', NULL,   '0300-0000002'),
 ('Sara (IT Support)',   'it@hostel.test',    '$2y$10$ZbDpNHEYFuuleZhtof4RnOL3Dymo8JmxEbg6RVYoYjM8UiErGFvRG', 'staff', NULL,   '0300-0000003'),
 ('Ali Khan',      'resident@hostel.test', '$2y$10$ZbDpNHEYFuuleZhtof4RnOL3Dymo8JmxEbg6RVYoYjM8UiErGFvRG', 'resident', 'B-204', '0300-0000004'),
 ('Hina Shah',     'hina@hostel.test',     '$2y$10$ZbDpNHEYFuuleZhtof4RnOL3Dymo8JmxEbg6RVYoYjM8UiErGFvRG', 'resident', 'A-112', '0300-0000005');

INSERT INTO complaints (ticket_no, resident_id, category_id, title, description, room_no, priority, status, assigned_to, created_at, updated_at, resolved_at) VALUES
 ('HC-1001', 4, 2, 'Wi-Fi drops every evening', 'Connection disconnects between 8–11 PM on the 2nd floor of Block B.', 'B-204', 'High', 'In Progress', 3, '2026-11-20 20:15:00', '2026-11-21 10:00:00', NULL),
 ('HC-1002', 4, 1, 'No hot water in washroom', 'Geyser on floor 2 is not heating since morning.', 'B-204', 'Medium', 'Resolved', 2, '2026-11-18 07:40:00', '2026-11-18 16:30:00', '2026-11-18 16:30:00'),
 ('HC-1003', 5, 3, 'Tube light flickering', 'Main light in the room flickers and buzzes.', 'A-112', 'Low', 'Pending', NULL, '2026-11-25 18:05:00', '2026-11-25 18:05:00', NULL);

INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note, created_at) VALUES
 (1, 4, NULL, 'Pending', 'Complaint filed.', '2026-11-20 20:15:00'),
 (1, 1, NULL, NULL, 'Assigned to Sara (IT Support).', '2026-11-21 09:00:00'),
 (1, 3, 'Pending', 'In Progress', 'Checking the access point on floor 2. Replacement router ordered.', '2026-11-21 10:00:00'),
 (2, 4, NULL, 'Pending', 'Complaint filed.', '2026-11-18 07:40:00'),
 (2, 2, 'Pending', 'In Progress', 'Technician on the way.', '2026-11-18 09:10:00'),
 (2, 2, 'In Progress', 'Resolved', 'Heating element replaced. Hot water restored.', '2026-11-18 16:30:00'),
 (3, 5, NULL, 'Pending', 'Complaint filed.', '2026-11-25 18:05:00');
