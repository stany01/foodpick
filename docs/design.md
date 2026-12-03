# FoodPick｜系統設計文件（System Design）

## 1. 技術選型與架構總覽
- **前端**：HTML5、CSS3（RWD 手機優先介面）、Vanilla JavaScript、PWA（`manifest.webmanifest`、`sw.js`）
- **後端**：PHP 8+（JSON REST-like API，單一入口 `api/index.php`）
- **資料庫**：MySQL / MariaDB（InnoDB，`utf8mb4_unicode_ci`，PDO 預備陳述式）
- **靜態備份資料**：`data/restaurants.json`（供版本控管與素材查核對照）

```text
[手機 / 電腦瀏覽器 (PWA)]
       │  fetch() + CSRF Token (JSON)
       ▼
[Apache + PHP API (api/index.php, api/functions.php)]
       │  PDO Prepared Statements
       ▼
[MySQL 資料庫 (foodpick)]
```

---

## 2. 頁面設計（P01～P03 與延伸分頁）

| 頁面編號 | 頁面名稱 | 主要元件與互動設計 | 資料流向 |
| :--- | :--- | :--- | :--- |
| **P01** | 餐廳篩選頁 | 飢餓度按鈕、預算／步行時間／料理下拉選單、未探索勾選框、候選餐廳卡片清單 | 讀取 `restaurants` → 前端即時交集篩選 → 輸出 `filteredRows` |
| **P02** | 轉盤與抽籤結果 | 抽籤動畫觸發按鈕、結果 Modal（店名、價格、步行時間、Google Maps 導航、星等心得回報） | 接收 P01 的 `filteredRows` → 隨機抽取 1 筆 → 回報寫入 `visits` |
| **P03** | 投票房間與結果（規劃） | 建立房間按鈕、分享連結複製區、投票選項清單、即時票數長條圖與最高票／平手加抽區 | 接收 P01 的 `filteredRows` → 寫入 `vote_rooms` → 各裝置以 `?room=CODE` 讀取並寫入 `vote_ballots` |
| **延伸頁** | 任務／圖鑑／成就／管理 | 每日與每週任務卡、已解鎖圖鑑格、XP 進度條與徽章、帳號登入與餐廳 CRUD 管理表單 | 透過 `api/index.php` 讀寫 `daily_missions`、`weekly_missions`、`users`、`restaurants` |

---

## 3. 資料儲存設計

### 3.1 餐廳資料儲存（已實作）
- **主儲存**：MySQL `restaurants` 資料表，欄位包含 `id`、`name`、`category`、`price`、`walking_minutes`、`fullness`、`address`、`map_url`、`description`、`is_demo`、`is_active`。
- **素材與查核對照檔**：`data/restaurants.json`，額外記錄 `campus_origin`（統一出發點）、`price_range`、`source`（資料來源）與 `verified_date`（查核日期）。
- **軟刪除設計**：於管理介面移除餐廳時將 `is_active` 設為 `0`，保留歷史 `visits` 關聯紀錄不中斷。

### 3.2 投票房間儲存設計（F03 規劃架構）
為確保兩台不同裝置透過分享連結看到相同的候選清單與票數，採後端 MySQL 共用儲存（不依賴單機 `localStorage`）：

1. **`vote_rooms`（投票房間表）**
   - `id` (PK)、`room_code` (CHAR(8) UNIQUE，分享連結識別碼)
   - `title` (VARCHAR，例：今日午餐投票)
   - `candidate_ids_json` (JSON，**開房當下的候選餐廳 ID 快照**，避免後續店家資料變動影響該房間選項)
   - `status` (`open` / `closed`)、`created_at`、`expires_at`
2. **`vote_ballots`（投票紀錄表）**
   - `id` (PK)、`room_id` (FK → `vote_rooms.id`)、`restaurant_id` (FK → `restaurants.id`)
   - `voter_token` (CHAR(64)，裝置識別碼)
   - `UNIQUE KEY uq_room_voter (room_id, voter_token)`（防止同一裝置重複投票）
   - `created_at`

### 3.3 現有 V2 其他核心資料表（已實作）
- `users`：儲存訪客 `guest_token`、註冊帳號 `username`、`password_hash`、`display_name`、`xp`。
- `visits`：儲存用餐紀錄、星等 `rating`、心得 `note`、`xp_earned`，以 `(user_id, restaurant_id, visit_date)` 防同日重複打卡。
- `daily_missions` / `weekly_missions`：儲存每日 3 項與每週 2 項探索任務與完成狀態。

---

## 4. 安全與資料一致性設計
- 所有資料庫查詢使用 PDO 預備陳述式（Prepared Statements）防止 SQL Injection。
- 所有 `POST` API 皆驗證 `X-CSRF-Token` Header。
- 用餐回報與投票寫入皆包覆於資料庫交易（Transaction）內，確保票數／XP 累加與防重複檢查具備原子性。
- 資料庫帳密透過 `api/config.local.php` 覆寫並列入 `.gitignore`，避免憑證上傳至 GitHub。
