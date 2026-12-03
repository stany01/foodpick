# FoodPick｜AI 交叉檢核紀錄（AI Review）

本文件保留專題規劃與開發過程中，透過 AI 進行檢核的關鍵討論、發現之潛在問題、團隊處理決定與實際修訂證據。

---

## 一、檢核紀錄總表

| 編號 | 檢核日期 | 檢核對象 | 檢核發現（問題或風險） | 團隊處理決定 | 修訂證據（檔案與位置） |
| :--- | :--- | :--- | :--- | :--- | :--- |
| R01 | 2026-12-03 | 產品定位與留存機制 | 業師質疑單純隨機抽籤或排行榜容易淪為一次性 App，使用者開一次就不再回訪。 | 保留核心篩選與抽籤，加入用餐紀錄、每日／每週任務、XP 與圖鑑收藏。 | `README.md`、`docs/requirements.md`（第 3 節）、`api/functions.php` |
| R02 | 2026-12-03 | 開發可行性與時程 | 剩餘開發時間約一個多月，若納入 GPS 到訪驗證、背景計步與生成式 AI 恐無法如期完成。 | 縮減為 PWA MVP，以「我真的吃過了」自行回報代替 GPS，以規則模板產生每日任務。 | `docs/requirements.md`、`api/functions.php`（`ensureMissions`） |
| R03 | 2026-12-03 | F01 / F02 / F03 例外處理 | 篩選無結果（0 家）時，個人轉盤與多人投票兩條流程都缺少候選店家。 | 在篩選頁提供修改條件提示，且候選清單為空時強制停用抽籤與開房按鈕。 | `docs/requirements.md`（F01～F03 例外情境）、`assets/app.js`（`$('#pick').disabled = !rows.length`） |
| R04 | 2026-12-03 | F03 多人共享投票架構 | 分享連結須讓不同裝置讀到同一組店家與票數，不能使用單機 `localStorage`。 | 改以 MySQL `vote_rooms` 保存開房當下的候選清單快照（`candidate_ids_json`），並以 `room_code` 讀取、以 `voter_token` 防重複投票、平手時提供加抽。 | `docs/requirements.md`（F03）、`docs/design.md`（第 3.2 節）、`docs/tasks.md`（T04、T05） |
| R06 | 2026-12-03 | 團隊資料庫同步 | 本機 XAMPP MySQL 無法跨電腦即時互通，組員新增餐廳需手動匯出匯入。 | 改採「程式碼走 GitHub、資料走雲端共用 MySQL」架構；於 `db.php` 加入 SSL 支援，並以 `config.local.php` 隔離帳密（不進 Git）。 | `src/api/db.php`、`src/api/config.local.php.example`、`.gitignore` |
| R05 | 2026-12-03 | 餐廳資料一致性 | 步行時間若無統一基準，不同組員填寫的分鐘數無法公平比較；且未查核店家不可混充真實資料。 | 統一以「國北護石牌校區校門口」為出發點，於 `data/restaurants.json` 記錄來源與查核日期，並將示範資料明確標示 `示範｜` 與 `is_demo`。 | `data/restaurants.json`、`AGENTS.md`（第 3 節）、`assets/asset-manifest.csv` |

---

## 二、後續交叉檢核待辦（完整規格與 F03 開發完成後執行）
- [ ] **文件一致性複核**：確認 `docs/requirements.md`（F01～F03）、`docs/design.md`（P01～P03 與 SQL Schema）與 `docs/tasks.md`（T01～T05）之編號與欄位名稱 100% 吻合。
- [ ] **實機跨裝置驗收**：完成 T04、T05 後，使用兩台裝置實測投票房間連結、票數同步與平手加抽，將截圖與測試結果補記於本文件。
- [ ] **真實資料查核**：將 `data/restaurants.json` 與資料庫中的 12 筆示範資料全數替換為已查核之石牌周邊真實店家後，更新 `assets/asset-manifest.csv` 查核日期。
