SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

USE finweb;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50),
    password VARCHAR(255),
    email VARCHAR(100),
    role VARCHAR(20) DEFAULT 'user',
    phone VARCHAR(20),
    postcode VARCHAR(10),
    address VARCHAR(255),
    address_detail VARCHAR(255),
    created_at DATETIME DEFAULT NOW()
);

CREATE TABLE accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    account_number VARCHAR(20),
    balance DECIMAL(15,2) DEFAULT 0,
    created_at DATETIME DEFAULT NOW()
);

CREATE TABLE transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    from_account VARCHAR(20),
    to_account VARCHAR(20),
    to_name VARCHAR(50),
    amount DECIMAL(15,2),
    memo VARCHAR(255),
    status VARCHAR(20) DEFAULT 'success',
    created_at DATETIME DEFAULT NOW()
);

CREATE TABLE board (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    title VARCHAR(255),
    content TEXT,
    file_path VARCHAR(255),
    created_at DATETIME DEFAULT NOW()
);

CREATE TABLE fds_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100),
    ip_address VARCHAR(50),
    amount DECIMAL(15,2),
    risk_score INT DEFAULT 0,
    flagged TINYINT DEFAULT 0,
    reason VARCHAR(255),
    created_at DATETIME DEFAULT NOW()
);

-- ══════════════════════════════
-- USERS
-- ══════════════════════════════
INSERT INTO users (username, password, email, role, phone, created_at) VALUES
('admin',    'admin1234', 'admin@example.test',    'admin', '010-0000-0001', '2024-01-05 09:00:00'),
('kim_js',   'kim1234',   'kim@example.test',     'user',  '010-0000-0002', '2024-02-10 11:23:00'),
('lee_mj',   'lee1234',   'lee@example.test',     'user',  '010-0000-0003', '2024-03-15 14:05:00'),
('park_sh',  'park1234',  'park@example.test',    'user',  '010-0000-0004', '2024-04-20 09:45:00'),
('choi_yj',  'choi1234',  'choi@example.test',     'user',  '010-0000-0005', '2024-05-08 16:30:00'),
('jung_hw',  'jung1234',  'jung@example.test',  'user',  '010-0000-0006', '2024-06-01 10:10:00');

-- ══════════════════════════════
-- ACCOUNTS
-- ══════════════════════════════
INSERT INTO accounts (user_id, account_number, balance, created_at) VALUES
(1, '1000-0001', 99999999.00, '2024-01-05 09:00:00'),
(2, '1000-0002', 3847200.00,  '2024-02-10 11:23:00'),
(3, '1000-0003', 1250000.00,  '2024-03-15 14:05:00'),
(4, '1000-0004', 8920000.00,  '2024-04-20 09:45:00'),
(5, '1000-0005', 540000.00,   '2024-05-08 16:30:00'),
(6, '1000-0006', 2310000.00,  '2024-06-01 10:10:00');

-- ══════════════════════════════
-- TRANSACTIONS (to_name 포함)
-- ══════════════════════════════
INSERT INTO transactions (from_account, to_account, to_name, amount, memo, status, created_at) VALUES
('1000-0001', '1000-0002', '김지수', 3200000.00, '3월 급여',         'success', '2025-03-25 09:00:00'),
('1000-0002', '1000-0003', '이민지', 500000.00,  '3월 월세 분담',    'success', '2025-03-25 11:30:00'),
('1000-0002', '1000-0005', '최유진', 45000.00,   '점심값',           'success', '2025-03-26 13:10:00'),
('1000-0002', '1000-0004', '박성호', 120000.00,  '생일선물',         'success', '2025-03-27 18:00:00'),
('1000-0002', '1000-0003', '이민지', 17000.00,   'Netflix 구독',     'success', '2025-03-28 00:01:00'),
('1000-0002', '1000-0006', '정현우', 30000.00,   '커피값 n빵',       'success', '2025-03-29 15:20:00'),
('1000-0001', '1000-0003', '이민지', 2800000.00, '3월 급여',         'success', '2025-03-25 09:00:00'),
('1000-0003', '1000-0002', '김지수', 200000.00,  '빌린돈 갚기',      'success', '2025-03-26 20:00:00'),
('1000-0003', '1000-0005', '최유진', 89000.00,   '마트',             'success', '2025-03-27 19:30:00'),
('1000-0001', '1000-0004', '박성호', 4100000.00, '3월 급여',         'success', '2025-03-25 09:00:00'),
('1000-0004', '1000-0002', '김지수', 150000.00,  '회식비',           'success', '2025-03-28 22:00:00'),
('1000-0004', '1000-0006', '정현우', 300000.00,  '공과금',           'success', '2025-03-30 10:00:00'),
('1000-0001', '1000-0005', '최유진', 2200000.00, '3월 급여',         'success', '2025-03-25 09:00:00'),
('1000-0005', '1000-0003', '이민지', 6500.00,    '카페',             'success', '2025-03-26 08:45:00'),
('1000-0005', '1000-0004', '박성호', 13500.00,   '편의점',           'success', '2025-03-27 23:10:00'),
('1000-0001', '1000-0006', '정현우', 3500000.00, '3월 급여',         'success', '2025-03-25 09:00:00'),
('1000-0006', '1000-0002', '김지수', 50000.00,   '택시비 정산',      'success', '2025-03-29 01:30:00'),
('1000-0006', '1000-0004', '박성호', 200000.00,  '여행경비',         'success', '2025-03-30 14:00:00'),
('1000-0004', '1000-0001', '관리자', 5500000.00, '전세 보증금 일부', 'success', '2025-03-31 10:00:00'),
('1000-0002', '1000-0001', '관리자', 6000000.00, '중고차 구매',      'success', '2025-04-01 16:00:00');

-- ══════════════════════════════
-- FDS_LOG
-- ══════════════════════════════
INSERT INTO fds_log (user_id, action, ip_address, amount, risk_score, flagged, reason, created_at) VALUES
(2, 'login',     '192.168.0.10', 0,          10, 0, '정상 로그인',        '2025-03-25 08:55:00'),
(3, 'login',     '192.168.0.11', 0,          10, 0, '정상 로그인',        '2025-03-25 08:58:00'),
(2, 'transfer',  '192.168.0.10', 500000,     20, 0, '정상',               '2025-03-25 11:30:00'),
(4, 'transfer',  '192.168.0.12', 5500000,    60, 1, '고액 송금 모니터링', '2025-03-31 10:00:00'),
(2, 'transfer',  '192.168.0.10', 6000000,    65, 1, '고액 송금 모니터링', '2025-04-01 16:00:00'),
(5, 'login',     '10.0.0.55',    0,          75, 1, '야간 로그인 시도',   '2025-03-30 23:00:00'),
(5, 'transfer',  '10.0.0.55',    13500,      30, 0, '야간 소액 송금',     '2025-03-27 23:10:00'),
(3, 'login_fail','192.168.1.99', 0,          50, 1, '로그인 3회 실패',    '2025-03-29 02:10:00');