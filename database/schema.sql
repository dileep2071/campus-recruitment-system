-- CampusConnect educational simulation only
-- The CLI installer resets all tables and demo uploads when run with --fresh
CREATE DATABASE IF NOT EXISTS campus_recruitment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_recruitment;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS offers;
DROP TABLE IF EXISTS interviews;
DROP TABLE IF EXISTS interview_slots;
DROP TABLE IF EXISTS application_events;
DROP TABLE IF EXISTS applications;
DROP TABLE IF EXISTS jobs;
DROP TABLE IF EXISTS drives;
DROP TABLE IF EXISTS resumes;
DROP TABLE IF EXISTS recruiter_profiles;
DROP TABLE IF EXISTS student_profiles;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('student','recruiter','admin') NOT NULL DEFAULT 'student',
    status ENUM('pending','active','suspended','rejected') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
    user_id INT UNSIGNED PRIMARY KEY,
    roll_number VARCHAR(40) NOT NULL UNIQUE,
    branch VARCHAR(60) NOT NULL,
    graduation_year INT UNSIGNED NOT NULL,
    cgpa DECIMAL(3,2) UNSIGNED NOT NULL,
    skills VARCHAR(1000) NULL,
    bio VARCHAR(1000) NULL,
    resume_id INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_student_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_student_cgpa CHECK (cgpa BETWEEN 0 AND 10),
    CONSTRAINT chk_student_year CHECK (graduation_year BETWEEN 2000 AND 2100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recruiter_profiles (
    user_id INT UNSIGNED PRIMARY KEY,
    company VARCHAR(120) NOT NULL,
    designation VARCHAR(100) NOT NULL,
    website VARCHAR(255) NULL,
    about VARCHAR(1500) NULL,
    approved_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_recruiter_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_recruiter_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE drives (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('draft','open','closed') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_drive_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_drive_status_dates (status, start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    drive_id INT UNSIGNED NOT NULL,
    recruiter_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    company VARCHAR(120) NOT NULL,
    location VARCHAR(150) NOT NULL,
    job_type ENUM('internship','full_time') NOT NULL DEFAULT 'full_time',
    work_mode ENUM('onsite','remote','hybrid') NOT NULL DEFAULT 'onsite',
    min_cgpa DECIMAL(3,2) UNSIGNED NOT NULL DEFAULT 0,
    eligible_branches VARCHAR(255) NOT NULL,
    graduation_year INT UNSIGNED NOT NULL,
    openings INT UNSIGNED NOT NULL DEFAULT 1,
    salary_min DECIMAL(8,2) UNSIGNED NULL,
    salary_max DECIMAL(8,2) UNSIGNED NULL,
    description TEXT NOT NULL,
    requirements TEXT NOT NULL,
    deadline DATE NOT NULL,
    status ENUM('pending','approved','rejected','closed') NOT NULL DEFAULT 'pending',
    admin_note VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_job_drive FOREIGN KEY (drive_id) REFERENCES drives(id) ON DELETE RESTRICT,
    CONSTRAINT fk_job_recruiter FOREIGN KEY (recruiter_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_job_cgpa CHECK (min_cgpa BETWEEN 0 AND 10),
    CONSTRAINT chk_job_openings CHECK (openings BETWEEN 1 AND 10000),
    CONSTRAINT chk_job_salary CHECK (salary_min IS NULL OR salary_max IS NULL OR salary_max >= salary_min),
    INDEX idx_job_status_deadline (status, deadline),
    INDEX idx_job_recruiter (recruiter_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE resumes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(64) NOT NULL UNIQUE,
    mime VARCHAR(100) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_resume_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_resume_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE applications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    job_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    recruiter_id INT UNSIGNED NOT NULL,
    resume_id INT UNSIGNED NOT NULL,
    cover_letter VARCHAR(2000) NULL,
    status ENUM('applied','shortlisted','interview_scheduled','interviewed','offer_pending','hired','rejected','withdrawn','offer_declined') NOT NULL DEFAULT 'applied',
    recruiter_note VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_application_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE RESTRICT,
    CONSTRAINT fk_application_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_application_recruiter FOREIGN KEY (recruiter_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_application_resume FOREIGN KEY (resume_id) REFERENCES resumes(id) ON DELETE RESTRICT,
    UNIQUE KEY uq_application (job_id, student_id),
    INDEX idx_application_student (student_id, status),
    INDEX idx_application_recruiter (recruiter_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE application_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id INT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL,
    note VARCHAR(500) NOT NULL,
    changed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_event_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_event_application (application_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE interview_slots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    panel_email VARCHAR(150) NOT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    status ENUM('available','booked') NOT NULL DEFAULT 'available',
    active_interview_id INT UNSIGNED NULL UNIQUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_panel_slot (panel_email, start_at),
    CONSTRAINT chk_slot_times CHECK (end_at > start_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE interviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    application_id INT UNSIGNED NOT NULL,
    job_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    recruiter_id INT UNSIGNED NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    mode ENUM('online','onsite') NOT NULL DEFAULT 'online',
    location VARCHAR(255) NOT NULL,
    panel_name VARCHAR(100) NOT NULL,
    panel_email VARCHAR(150) NOT NULL,
    status ENUM('scheduled','completed','cancelled','no_show') NOT NULL DEFAULT 'scheduled',
    feedback VARCHAR(2000) NULL,
    scheduled_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_interview_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE RESTRICT,
    CONSTRAINT fk_interview_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE RESTRICT,
    CONSTRAINT fk_interview_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_interview_recruiter FOREIGN KEY (recruiter_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_interview_slot FOREIGN KEY (slot_id) REFERENCES interview_slots(id) ON DELETE RESTRICT,
    CONSTRAINT fk_interview_scheduler FOREIGN KEY (scheduled_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_interview_times CHECK (end_at > start_at),
    INDEX idx_interview_student_times (student_id, status, start_at),
    INDEX idx_interview_recruiter (recruiter_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE offers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    application_id INT UNSIGNED NOT NULL,
    job_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    recruiter_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    package DECIMAL(8,2) UNSIGNED NOT NULL,
    joining_date DATE NOT NULL,
    status ENUM('pending','accepted','declined','withdrawn') NOT NULL DEFAULT 'pending',
    note VARCHAR(2000) NULL,
    responded_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_offer_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE RESTRICT,
    CONSTRAINT fk_offer_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE RESTRICT,
    CONSTRAINT fk_offer_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_offer_recruiter FOREIGN KEY (recruiter_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_offer_package CHECK (package BETWEEN 0.50 AND 100.00),
    INDEX idx_offer_application (application_id, status),
    INDEX idx_offer_student (student_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(500) NOT NULL,
    type ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_notification_user_read (user_id, is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NULL,
    subject VARCHAR(150) NOT NULL,
    message VARCHAR(2000) NOT NULL,
    status ENUM('new','in_progress','resolved') NOT NULL DEFAULT 'new',
    admin_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_message_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    description VARCHAR(500) NOT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_activity_created (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (setting_key, setting_value) VALUES
('office_name', 'CampusConnect Placement Office'),
('support_email', 'placements@campusconnect.local'),
('max_resume_mb', '2'),
('interview_duration', '60'),
('interview_horizon', '60'),
('announcement', 'Educational simulation only. Companies, people, resumes, interviews and offers are fictional.');

-- Demo passwords: Admin@123, Student@123 and Recruit@123
INSERT INTO users (id, name, email, phone, password, role, status) VALUES
(1, 'Placement Administrator', 'admin@campusconnect.local', '9000011111', '$2y$12$fDAr.l6mYVZY/osUEmR4RulQlgVwxh/mda3oEnqZ9X3Tc4LXoro4W', 'admin', 'active'),
(2, 'Aarav Sharma', 'aarav@student.local', '9000022222', '$2y$12$0XxIT0jggAO7YB.fsvjyQeC2ZRwdUkenITLay4uBKErvmqnvyTJzy', 'student', 'active'),
(3, 'Meera Patel', 'meera@student.local', '9000033333', '$2y$12$0XxIT0jggAO7YB.fsvjyQeC2ZRwdUkenITLay4uBKErvmqnvyTJzy', 'student', 'active'),
(4, 'Nisha Verma', 'talent@nexora.local', '9000044444', '$2y$12$SrPq7XUxpcavtxnmagq1/eFD9tWSAVyL9nHBqJT8xguLLDGH2MVhS', 'recruiter', 'active'),
(5, 'Rahul Singh', 'pending@brighthire.local', '9000055555', '$2y$12$SrPq7XUxpcavtxnmagq1/eFD9tWSAVyL9nHBqJT8xguLLDGH2MVhS', 'recruiter', 'pending'),
(6, 'Suspended Student', 'suspended@student.local', '9000066666', '$2y$12$0XxIT0jggAO7YB.fsvjyQeC2ZRwdUkenITLay4uBKErvmqnvyTJzy', 'student', 'suspended'),
(7, 'Kabir Rao', 'hr@quantel.local', '9000077777', '$2y$12$SrPq7XUxpcavtxnmagq1/eFD9tWSAVyL9nHBqJT8xguLLDGH2MVhS', 'recruiter', 'active');

INSERT INTO student_profiles (user_id, roll_number, branch, graduation_year, cgpa, skills, bio, resume_id) VALUES
(2, 'CS2026-001', 'CSE', 2026, 8.20, 'PHP, MySQL, JavaScript, Python, Team leadership', 'Final-year computing student interested in scalable web products.', 1),
(3, 'EC2026-014', 'ECE', 2026, 7.10, 'Java, SQL, Communication, Embedded systems', 'Electronics graduate with analytics and product interests.', 2),
(6, 'CS2026-099', 'CSE', 2026, 6.00, 'HTML, CSS', 'Suspended demonstration profile.', NULL);

INSERT INTO recruiter_profiles (user_id, company, designation, website, about, approved_by) VALUES
(4, 'Nexora Technologies', 'University Hiring Lead', 'https://example.com/nexora', 'Fictional product engineering company for placement demonstrations.', 1),
(5, 'BrightHire Studios', 'Talent Partner', 'https://example.com/brighthire', 'Pending fictional recruiter profile used to demonstrate approval.', NULL),
(7, 'Quantel Analytics', 'Campus Recruitment Manager', 'https://example.com/quantel', 'Fictional analytics company for placement demonstrations.', 1);

INSERT INTO drives (id, reference, title, description, start_date, end_date, status, created_by) VALUES
(1, 'CMP-DRIVE-2026', 'Annual Placement Drive 2026', 'Fictional final-year recruitment drive for engineering and analytics roles.', DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 60 DAY), 'open', 1),
(2, 'CMP-DRIVE-INT26', 'Graduate Internship Drive', 'Fictional final-year internship drive with mentored product teams.', DATE_SUB(CURRENT_DATE, INTERVAL 10 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 45 DAY), 'open', 1);

INSERT INTO jobs (id, reference, drive_id, recruiter_id, title, company, location, job_type, work_mode, min_cgpa, eligible_branches, graduation_year, openings, salary_min, salary_max, description, requirements, deadline, status, admin_note) VALUES
(1, 'CMP-JOB-1001', 1, 4, 'Graduate Software Engineer', 'Nexora Technologies', 'Hyderabad', 'full_time', 'hybrid', 6.50, 'CSE,IT,ECE', 2026, 4, 6.00, 8.00, 'Build and maintain fictional web products with a mentored graduate engineering team.', 'Strong programming fundamentals, databases, web technologies and communication.', DATE_ADD(CURRENT_DATE, INTERVAL 15 DAY), 'approved', NULL),
(2, 'CMP-JOB-1002', 1, 7, 'Data Analyst', 'Quantel Analytics', 'Bengaluru', 'full_time', 'onsite', 7.00, 'CSE,IT,ECE', 2026, 2, 8.00, 10.00, 'Turn fictional campus datasets into clear dashboards and decision-ready analysis.', 'SQL, spreadsheets, statistics, Python basics and data storytelling.', DATE_ADD(CURRENT_DATE, INTERVAL 20 DAY), 'approved', NULL),
(3, 'CMP-JOB-1003', 1, 5, 'Talent Acquisition Associate', 'BrightHire Studios', 'Pune', 'full_time', 'hybrid', 6.00, 'CSE,ECE,ME', 2026, 2, 4.00, 5.00, 'Pending fictional role used to demonstrate administrator job approval.', 'Communication, coordination and basic applicant tracking knowledge.', DATE_ADD(CURRENT_DATE, INTERVAL 25 DAY), 'pending', NULL),
(4, 'CMP-JOB-1004', 2, 4, 'Product Design Intern', 'Nexora Technologies', 'Remote', 'internship', 'remote', 6.00, 'CSE,IT,ECE,ME', 2026, 3, 2.00, 3.00, 'Prototype accessible student workflows with a fictional product design mentor.', 'Portfolio, Figma basics, HTML/CSS and user-research curiosity.', DATE_ADD(CURRENT_DATE, INTERVAL 10 DAY), 'approved', NULL);

INSERT INTO resumes (id, user_id, original_name, stored_name, mime, size_bytes) VALUES
(1, 2, 'Aarav-Sharma-Demo-Resume.pdf', 'seed-aarav.pdf', 'application/pdf', 1024),
(2, 3, 'Meera-Patel-Demo-Resume.pdf', 'seed-meera.pdf', 'application/pdf', 1024);

INSERT INTO applications (id, reference, job_id, student_id, recruiter_id, resume_id, cover_letter, status, recruiter_note) VALUES
(1, 'CMP-APP-1001', 1, 2, 4, 1, 'I am excited to learn with the fictional Nexora engineering team.', 'shortlisted', 'Strong demo profile for the graduate engineering pipeline.'),
(2, 'CMP-APP-1002', 2, 2, 7, 1, 'My SQL and Python projects align with this fictional analyst role.', 'applied', NULL),
(3, 'CMP-APP-1003', 1, 3, 4, 2, 'I would welcome the opportunity to discuss my analytics and electronics projects.', 'interview_scheduled', 'Shortlisted for a technical conversation.'),
(4, 'CMP-APP-1004', 4, 2, 4, 1, 'I enjoy accessible interface design and frontend prototyping.', 'offer_pending', 'Demo internship offer prepared by the recruiter.');

INSERT INTO application_events (application_id, status, note, changed_by, created_at)
SELECT id, status, 'Seeded demonstration event', recruiter_id, created_at FROM applications;
INSERT INTO application_events (application_id, status, note, changed_by, created_at) VALUES
(4, 'interviewed', 'Seeded completed portfolio interview', 4, DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO interview_slots (id, panel_email, start_at, end_at, status, active_interview_id) VALUES
(1, 'hr@nexora.local', DATE_ADD(DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY), INTERVAL 10 HOUR), DATE_ADD(DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY), INTERVAL 11 HOUR), 'booked', NULL),
(2, 'hr@nexora.local', DATE_SUB(DATE_ADD(CURRENT_DATE, INTERVAL 14 HOUR), INTERVAL 1 DAY), DATE_SUB(DATE_ADD(CURRENT_DATE, INTERVAL 15 HOUR), INTERVAL 1 DAY), 'available', NULL);

INSERT INTO interviews (id, reference, application_id, job_id, student_id, recruiter_id, slot_id, start_at, end_at, mode, location, panel_name, panel_email, status, feedback, scheduled_by) VALUES
(1, 'CMP-INT-1001', 3, 1, 3, 4, 1, DATE_ADD(DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY), INTERVAL 10 HOUR), DATE_ADD(DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY), INTERVAL 11 HOUR), 'online', 'Fictional meeting room link', 'Nisha Verma', 'hr@nexora.local', 'scheduled', NULL, 4),
(2, 'CMP-INT-1002', 4, 4, 2, 4, 2, DATE_SUB(DATE_ADD(CURRENT_DATE, INTERVAL 14 HOUR), INTERVAL 1 DAY), DATE_SUB(DATE_ADD(CURRENT_DATE, INTERVAL 15 HOUR), INTERVAL 1 DAY), 'onsite', 'Fictional campus design studio', 'Nisha Verma', 'hr@nexora.local', 'completed', 'Strong fictional portfolio and accessible prototyping discussion.', 4);
UPDATE interview_slots SET active_interview_id = 1 WHERE id = 1;

INSERT INTO offers (id, reference, application_id, job_id, student_id, recruiter_id, title, package, joining_date, status, note) VALUES
(1, 'CMP-OFFER-1001', 4, 4, 2, 4, 'Product Design Intern', 3.00, DATE_ADD(CURRENT_DATE, INTERVAL 60 DAY), 'pending', 'Fictional offer for interface demonstration only.');

INSERT INTO notifications (user_id, title, message, type) VALUES
(2, 'Welcome to CampusConnect', 'Explore fictional drives, track applications and respond to your demo internship offer.', 'info'),
(2, 'Application shortlisted', 'CMP-APP-1001 was shortlisted by Nexora Technologies.', 'success'),
(2, 'Offer awaiting response', 'Review CMP-OFFER-1001 and accept or decline the fictional offer.', 'warning'),
(3, 'Interview scheduled', 'CMP-INT-1001 is scheduled for your demo graduate engineer application.', 'info'),
(4, 'Recruiter workspace ready', 'Review applications, schedule interviews and manage fictional offers.', 'success'),
(1, 'Recruiter approval pending', 'BrightHire Studios is waiting for placement-office approval.', 'warning');

INSERT INTO contact_messages (name, email, phone, subject, message, status) VALUES
('Demo Visitor', 'visitor@example.com', '9000088888', 'Placement drive guidance', 'Please explain how fictional student eligibility is checked.', 'new');
