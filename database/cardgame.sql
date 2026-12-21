CREATE DATABASE IF NOT EXISTS cardgame CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cardgame;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(40) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    password_encrypted TEXT NULL,
    display_name VARCHAR(60) NOT NULL,
    coins BIGINT NOT NULL DEFAULT 100000,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    status ENUM('active','locked') NOT NULL DEFAULT 'active',
    permissions JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (coins >= 0)
) ENGINE=InnoDB;

CREATE TABLE game_rooms (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_code VARCHAR(12) NOT NULL UNIQUE,
    game_type ENUM('tien_len','to_tom') NOT NULL,
    room_name VARCHAR(80) NOT NULL,
    password_hash VARCHAR(255) NULL,
    min_coins BIGINT NOT NULL DEFAULT 0,
    ante BIGINT UNSIGNED NOT NULL DEFAULT 1000,
    suit_order CHAR(4) NOT NULL DEFAULT 'DHCS',
    max_players TINYINT UNSIGNED NOT NULL DEFAULT 4,
    status ENUM('waiting','playing','finished') NOT NULL DEFAULT 'waiting',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rooms_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE room_players (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    seat_no TINYINT UNSIGNED NOT NULL,
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_room_user (room_id, user_id),
    UNIQUE KEY uq_room_seat (room_id, seat_no),
    CONSTRAINT fk_rp_room FOREIGN KEY (room_id) REFERENCES game_rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE game_states (
    room_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    state_json JSON NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_game_state_room FOREIGN KEY (room_id) REFERENCES game_rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE coin_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED NULL,
    amount BIGINT NOT NULL,
    balance_after BIGINT NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    admin_read_at TIMESTAMP NULL,
    CONSTRAINT fk_ct_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_ct_admin FOREIGN KEY (admin_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE game_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id BIGINT UNSIGNED NULL,
    game_type ENUM('tien_len','to_tom') NOT NULL,
    winner_id BIGINT UNSIGNED NULL,
    summary TEXT NULL,
    pot_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    commission_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    played_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_history_room FOREIGN KEY (room_id) REFERENCES game_rooms(id),
    CONSTRAINT fk_history_winner FOREIGN KEY (winner_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE coin_deposit_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    phone VARCHAR(20) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    review_note VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    INDEX idx_coin_deposit_status_created (status, created_at),
    CONSTRAINT fk_coin_deposit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_coin_deposit_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE coin_withdrawal_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    phone VARCHAR(20) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    review_note VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    INDEX idx_coin_withdrawal_status_created (status, created_at),
    CONSTRAINT fk_coin_withdrawal_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_coin_withdrawal_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE INDEX idx_users_role_status ON users(role, status);
CREATE INDEX idx_rooms_status_game ON game_rooms(status, game_type);
CREATE INDEX idx_coin_user_date ON coin_transactions(user_id, created_at);
