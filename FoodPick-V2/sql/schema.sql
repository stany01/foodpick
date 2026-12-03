CREATE DATABASE IF NOT EXISTS foodpick CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE foodpick;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  guest_token CHAR(64) NOT NULL UNIQUE,
  username VARCHAR(40) DEFAULT NULL UNIQUE,
  password_hash VARCHAR(255) DEFAULT NULL,
  display_name VARCHAR(60) NOT NULL DEFAULT '美食探險家',
  xp INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS restaurants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  category VARCHAR(40) NOT NULL,
  price INT UNSIGNED NOT NULL,
  walking_minutes TINYINT UNSIGNED NOT NULL,
  fullness ENUM('light','medium','heavy') NOT NULL DEFAULT 'medium',
  address VARCHAR(150) NOT NULL DEFAULT '',
  map_url VARCHAR(255) NOT NULL DEFAULT '',
  description VARCHAR(255) NOT NULL DEFAULT '',
  is_demo TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS visits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  restaurant_id INT UNSIGNED NOT NULL,
  visit_date DATE NOT NULL,
  rating TINYINT UNSIGNED DEFAULT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  xp_earned INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_visit_daily (user_id, restaurant_id, visit_date),
  INDEX idx_visits_user (user_id, visit_date),
  CONSTRAINT fk_visits_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_visits_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS daily_missions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  mission_date DATE NOT NULL,
  slot TINYINT UNSIGNED NOT NULL,
  kind VARCHAR(30) NOT NULL,
  target VARCHAR(40) NOT NULL DEFAULT '',
  title VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL,
  bonus_xp SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  completed_visit_id BIGINT UNSIGNED DEFAULT NULL,
  completed_at TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY uq_daily_slot (user_id, mission_date, slot),
  CONSTRAINT fk_missions_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_missions_visit FOREIGN KEY (completed_visit_id) REFERENCES visits(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS weekly_missions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  week_start DATE NOT NULL,
  slot TINYINT UNSIGNED NOT NULL,
  kind VARCHAR(30) NOT NULL,
  target_count TINYINT UNSIGNED NOT NULL DEFAULT 3,
  progress_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  title VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL,
  bonus_xp SMALLINT UNSIGNED NOT NULL DEFAULT 150,
  completed_at TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY uq_weekly_slot (user_id, week_start, slot),
  CONSTRAINT fk_weekly_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- 以下為初始示範店家，可直接在網頁「管理」分頁新增、編輯或停用，無需手動寫 SQL。
INSERT INTO restaurants (name, category, price, walking_minutes, fullness, address, description, is_demo) VALUES
('示範｜暖心牛肉麵', '麵食', 150, 8, 'heavy', '石牌路二段周邊', '濃郁紅燒牛肉麵與湯麵，示範資料', 1),
('示範｜石牌家常便當', '便當', 105, 5, 'heavy', '裕民一路周邊', '三菜一主菜家常便當，示範資料', 1),
('示範｜清爽輕食屋', '輕食', 85, 6, 'light', '明德路周邊', '手作三明治與生菜沙拉，示範資料', 1),
('示範｜小巷烏龍麵', '麵食', 120, 12, 'medium', '石牌夜市巷弄', 'Q彈讚岐烏龍麵，示範資料', 1),
('示範｜香香滷肉飯', '飯類', 75, 4, 'medium', '致遠一路周邊', '銅板價台式滷肉飯與燙青菜，示範資料', 1),
('示範｜韓式拌飯所', '飯類', 165, 15, 'heavy', '石牌捷運站周邊', '石鍋拌飯與韓式小菜，示範資料', 1),
('示範｜早午餐日常', '早午餐', 135, 7, 'medium', '明德捷運站周邊', '酥脆蛋餅與早午餐拼盤，示範資料', 1),
('示範｜蔬食小日子', '輕食', 110, 10, 'light', '石牌路一段周邊', '健康蔬食餐盒與輕食，示範資料', 1),
('示範｜日式咖哩食堂', '飯類', 145, 9, 'heavy', '裕民二路周邊', '厚切豬排咖哩飯，示範資料', 1),
('示範｜湯鍋小天地', '火鍋', 210, 14, 'heavy', '石牌商圈', '個人小火鍋，附白飯與飲料，示範資料', 1),
('示範｜平價乾麵站', '麵食', 70, 3, 'medium', '校門口步行圈', '招牌麻醬乾麵與黑白切，示範資料', 1),
('示範｜雙拼便當屋', '便當', 130, 11, 'heavy', '石牌路二段', '燒臘雙拼大份量便當，示範資料', 1);
