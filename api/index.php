<?php
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('session.gc_maxlifetime', '2592000');
session_set_cookie_params([
    'lifetime' => 2592000,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
date_default_timezone_set('Asia/Taipei');
require_once __DIR__ . '/functions.php';

try {
    $pdo = db();
    $user = currentUser($pdo);
    $action = (string)($_GET['action'] ?? 'bootstrap');

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'bootstrap') {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
        respond(['ok' => true, 'csrf' => $_SESSION['csrf'], 'is_admin' => !empty($_SESSION['is_admin']), 'data' => snapshot($pdo, $user)]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(['error' => '不支援的操作'], 405);
    }

    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($csrf) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $csrf)) {
        respond(['error' => '安全驗證失敗，請重新整理頁面'], 403);
    }

    $body = input();

    // 1. 記錄用餐
    if ($action === 'visit') {
        $rid = filter_var($body['restaurant_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $mid = filter_var($body['mission_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $rating = isset($body['rating']) && $body['rating'] !== '' ? filter_var($body['rating'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) : null;
        $note = trim((string)($body['note'] ?? ''));
        if (mb_strlen($note) > 250) $note = mb_substr($note, 0, 250);

        if (!$rid) respond(['error' => '請選擇餐廳'], 422);

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM restaurants WHERE id = ? AND is_active = 1');
            $stmt->execute([$rid]);
            $restaurant = $stmt->fetch();
            if (!$restaurant) {
                $pdo->rollBack();
                respond(['error' => '餐廳不存在'], 404);
            }

            $uid = (int)$user['id'];
            $today = date('Y-m-d');
            $visited = visitedIds($pdo, $uid);
            $first = !in_array((int)$rid, $visited, true);
            $bonus = 0;
            $mission = null;

            if ($mid) {
                $stmt = $pdo->prepare('SELECT * FROM daily_missions WHERE id = ? AND user_id = ? AND mission_date = ? FOR UPDATE');
                $stmt->execute([$mid, $uid, $today]);
                $mission = $stmt->fetch();
                if (!$mission || $mission['completed_at'] !== null) {
                    $pdo->rollBack();
                    respond(['error' => '任務不存在或已完成'], 422);
                }
                if (!matches($restaurant, $mission['kind'], $mission['target'], $visited)) {
                    $pdo->rollBack();
                    respond(['error' => '這家餐廳不符合所選任務的條件'], 422);
                }
                $bonus = (int)$mission['bonus_xp'];
            }

            $weeklyBonus = updateWeeklyMissions($pdo, $uid, currentWeekStart(), $first);
            $earned = 30 + ($first ? 20 : 0) + $bonus + $weeklyBonus;

            $stmt = $pdo->prepare('INSERT INTO visits (user_id, restaurant_id, visit_date, rating, note, xp_earned) VALUES (?, ?, ?, ?, ?, ?)');
            try {
                $stmt->execute([$uid, $rid, $today, $rating ?: null, $note, $earned]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $pdo->rollBack();
                    respond(['error' => '今天已記錄過這家餐廳，請明天再探索'], 409);
                }
                throw $e;
            }

            $visitId = (int)$pdo->lastInsertId();
            if ($mission) {
                $stmt = $pdo->prepare('UPDATE daily_missions SET completed_visit_id = ?, completed_at = NOW() WHERE id = ? AND completed_at IS NULL');
                $stmt->execute([$visitId, $mid]);
            }

            $stmt = $pdo->prepare('UPDATE users SET xp = xp + ? WHERE id = ?');
            $stmt->execute([$earned, $uid]);
            $pdo->commit();

            respond([
                'ok' => true,
                'message' => '探索紀錄已儲存',
                'earned_xp' => $earned,
                'weekly_bonus' => $weeklyBonus,
                'first_visit' => $first,
                'data' => snapshot($pdo, $user),
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    // 2. 註冊 / 訪客綁定帳號
    if ($action === 'register') {
        $username = trim((string)($body['username'] ?? ''));
        $password = (string)($body['password'] ?? '');
        $displayName = trim((string)($body['display_name'] ?? '')) ?: $username;

        if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
            respond(['error' => '帳號需為 3~30 碼英文字母、數字或底線'], 422);
        }
        if (strlen($password) < 4) {
            respond(['error' => '密碼至少需要 4 個字元'], 422);
        }

        $check = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $check->execute([$username]);
        if ($check->fetch()) {
            respond(['error' => '此帳號已被使用，請換一個'], 409);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (empty($user['username'])) {
            // 將目前訪客紀錄直接升級為正式帳號
            $stmt = $pdo->prepare('UPDATE users SET username = ?, password_hash = ?, display_name = ? WHERE id = ?');
            $stmt->execute([$username, $hash, mb_substr($displayName, 0, 60), $user['id']]);
            $_SESSION['user_id'] = (int)$user['id'];
        } else {
            $token = bin2hex(random_bytes(32));
            $stmt = $pdo->prepare('INSERT INTO users (guest_token, username, password_hash, display_name) VALUES (?, ?, ?, ?)');
            $stmt->execute([$token, $username, $hash, mb_substr($displayName, 0, 60)]);
            $_SESSION['user_id'] = (int)$pdo->lastInsertId();
        }
        $user = currentUser($pdo);
        respond(['ok' => true, 'message' => '帳號建立成功，已保留你的探索紀錄！', 'data' => snapshot($pdo, $user)]);
    }

    // 3. 登入帳號
    if ($action === 'login') {
        $username = trim((string)($body['username'] ?? ''));
        $password = (string)($body['password'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $target = $stmt->fetch();
        if (!$target || empty($target['password_hash']) || !password_verify($password, $target['password_hash'])) {
            respond(['error' => '帳號或密碼錯誤'], 401);
        }
        $_SESSION['user_id'] = (int)$target['id'];
        respond(['ok' => true, 'message' => '歡迎回來，' . $target['display_name'] . '！', 'data' => snapshot($pdo, $target)]);
    }

    // 4. 登出（切回訪客模式）
    if ($action === 'logout') {
        unset($_SESSION['user_id']);
        $user = currentUser($pdo);
        respond(['ok' => true, 'message' => '已登出，切換回訪客模式', 'data' => snapshot($pdo, $user)]);
    }

    // 4-1. 管理員驗證登入（新增／修改／移除餐廳用）
    if ($action === 'admin_login') {
        $cfg = loadConfig();
        $expectedUser = (string)($cfg['admin_user'] ?? '');
        $expectedPass = (string)($cfg['admin_pass'] ?? '');
        $inUser = trim((string)($body['username'] ?? ''));
        $inPass = (string)($body['password'] ?? '');

        if ($expectedUser === '' || $expectedPass === '') {
            respond(['error' => '系統尚未設定管理員帳密，請檢查 config.local.php'], 500);
        }
        if (!hash_equals($expectedUser, $inUser) || !hash_equals($expectedPass, $inPass)) {
            respond(['error' => '管理員帳號或密碼錯誤'], 401);
        }
        $_SESSION['is_admin'] = true;
        respond(['ok' => true, 'is_admin' => true, 'message' => '管理員驗證成功，現在可以新增或修改餐廳！']);
    }

    // 4-2. 管理員登出
    if ($action === 'admin_logout') {
        unset($_SESSION['is_admin']);
        respond(['ok' => true, 'is_admin' => false, 'message' => '已登出管理員模式']);
    }

    // 5. 新增或編輯餐廳（需管理員驗證）
    if ($action === 'save_restaurant') {
        if (empty($_SESSION['is_admin'])) {
            respond(['error' => '請先通過管理員驗證，才能新增或修改餐廳'], 401);
        }
        $id = !empty($body['id']) ? filter_var($body['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
        $name = trim((string)($body['name'] ?? ''));
        $category = trim((string)($body['category'] ?? ''));
        $price = filter_var($body['price'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9999]]);
        $walk = filter_var($body['walking_minutes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 120]]);
        $fullness = (string)($body['fullness'] ?? 'medium');
        $address = trim((string)($body['address'] ?? ''));
        $mapUrl = trim((string)($body['map_url'] ?? ''));
        $desc = trim((string)($body['description'] ?? ''));

        if ($name === '' || $category === '' || !$price || !$walk) {
            respond(['error' => '請完整填寫店名、料理類型、價格與步行時間'], 422);
        }
        if (!in_array($fullness, ['light', 'medium', 'heavy'], true)) $fullness = 'medium';

        if ($id) {
            $stmt = $pdo->prepare('UPDATE restaurants SET name=?, category=?, price=?, walking_minutes=?, fullness=?, address=?, map_url=?, description=?, is_demo=0 WHERE id=?');
            $stmt->execute([mb_substr($name, 0, 100), mb_substr($category, 0, 40), $price, $walk, $fullness, mb_substr($address, 0, 150), mb_substr($mapUrl, 0, 255), mb_substr($desc, 0, 255), $id]);
            $msg = '已更新餐廳資料';
        } else {
            $stmt = $pdo->prepare('INSERT INTO restaurants (name, category, price, walking_minutes, fullness, address, map_url, description, is_demo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)');
            $stmt->execute([mb_substr($name, 0, 100), mb_substr($category, 0, 40), $price, $walk, $fullness, mb_substr($address, 0, 150), mb_substr($mapUrl, 0, 255), mb_substr($desc, 0, 255)]);
            $msg = '已新增真實餐廳！';
        }
        respond(['ok' => true, 'message' => $msg, 'data' => snapshot($pdo, $user)]);
    }

    // 6. 停用（隱藏）餐廳（需管理員驗證）
    if ($action === 'delete_restaurant') {
        if (empty($_SESSION['is_admin'])) {
            respond(['error' => '請先通過管理員驗證，才能移除餐廳'], 401);
        }
        $id = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) respond(['error' => '缺少餐廳編號'], 422);
        $stmt = $pdo->prepare('UPDATE restaurants SET is_active = 0 WHERE id = ?');
        $stmt->execute([$id]);
        respond(['ok' => true, 'message' => '已移除該餐廳（歷史探索紀錄仍會保留）', 'data' => snapshot($pdo, $user)]);
    }

    respond(['error' => '找不到此功能'], 404);
} catch (PDOException $e) {
    error_log('FoodPick database: ' . $e->getMessage());
    respond(['error' => '資料庫連線或查詢失敗，請確認已匯入 sql/schema.sql 並啟動 MySQL'], 500);
} catch (Throwable $e) {
    error_log('FoodPick: ' . $e->getMessage());
    respond(['error' => '系統發生錯誤，請查看 PHP 錯誤紀錄'], 500);
}
