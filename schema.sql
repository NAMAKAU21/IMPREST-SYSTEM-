CREATE DATABASE IF NOT EXISTS nhrti_imprest CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE nhrti_imprest;

CREATE TABLE grades (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  subsistence DECIMAL(10,2) NOT NULL DEFAULT 0,
  lunch DECIMAL(10,2) NOT NULL DEFAULT 0
);

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  job_title VARCHAR(120),
  department VARCHAR(120),
  grade_id INT NULL,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (grade_id) REFERENCES grades(id)
);

CREATE TABLE user_offices (
  user_id INT NOT NULL,
  office ENUM('accounts','supervisor','hod','approver','finance') NOT NULL,
  PRIMARY KEY (user_id, office),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE imprests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  grade_name VARCHAR(80),
  destination VARCHAR(200) NOT NULL,
  purpose TEXT NOT NULL,
  depart_date DATE NOT NULL,
  return_date DATE NOT NULL,
  travel_mode ENUM('road','air') NOT NULL DEFAULT 'road',
  nights INT NOT NULL DEFAULT 0,
  per_diem DECIMAL(10,2) NOT NULL DEFAULT 0,
  lunch DECIMAL(10,2) NOT NULL DEFAULT 0,
  hotel DECIMAL(10,2) NOT NULL DEFAULT 0,
  fuel DECIMAL(10,2) NOT NULL DEFAULT 0,
  toll DECIMAL(10,2) NOT NULL DEFAULT 0,
  incidental DECIMAL(10,2) NOT NULL DEFAULT 0,
  communication DECIMAL(10,2) NOT NULL DEFAULT 0,
  other DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('accounts','supervisor','hod','approver','finance','disbursed','retire_pending','closed','returned') NOT NULL DEFAULT 'accounts',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  disbursed_at DATETIME NULL,
  spent DECIMAL(10,2) NULL,
  retire_notes TEXT NULL,
  closed_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE imprest_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  imprest_id INT NOT NULL,
  user_id INT NOT NULL,
  office VARCHAR(20) NULL,
  action VARCHAR(60) NOT NULL,
  note TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (imprest_id) REFERENCES imprests(id) ON DELETE CASCADE
);

CREATE TABLE attachments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  imprest_id INT NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(100) NOT NULL,
  FOREIGN KEY (imprest_id) REFERENCES imprests(id) ON DELETE CASCADE
);
