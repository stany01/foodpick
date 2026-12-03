<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function respond(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function input(): array {
    $body = file_get_contents('php://input');
    $value = json_decode($body ?: '{}', true);
    if (!is_array($value)) respond(['error' => 'JSON 格式錯誤'], 400);
    return $value;
}

function currentUser(PDO $pdo): array {
    if (!empty($_SESSION['user_id'])) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([(int)$_SESSION['user_id']]);
        $u = $stmt->fetch();
        if ($u) return $u;
        unset($_SESSION['user_id']);
    }
    if (!isset($_SESSION['guest_token'])) {
        $_SESSION['guest_token'] = bin2hex(random_bytes(32));
    }
    $token = $_SESSION['guest_token'];
    $stmt = $pdo->prepare('INSERT IGNORE INTO users (guest_token) VALUES (?)');
    $stmt->execute([$token]);
    $stmt = $pdo->prepare('SELECT * FROM users WHERE guest_token = ?');
    $stmt->execute([$token]);
    return $stmt->fetch();
}

function restaurants(PDO $pdo, bool $includeInactive = false): array {
    $sql = 'SELECT r.id, r.name, r.category, r.price, r.walking_minutes, r.fullness, r.address, r.map_url, r.description, r.is_demo, r.is_active,
                   ROUND(AVG(v.rating), 1) AS avg_rating, COUNT(v.rating) AS rating_count
            FROM restaurants r
            LEFT JOIN visits v ON v.restaurant_id = r.id AND v.rating IS NOT NULL ';
    if (!$includeInactive) {
        $sql .= 'WHERE r.is_active = 1 ';
    }
    $sql .= 'GROUP BY r.id ORDER BY r.is_active DESC, r.id ASC';
    return $pdo->query($sql)->fetchAll();
}

function visitedIds(PDO $pdo, int $uid): array {
    $stmt = $pdo->prepare('SELECT DISTINCT restaurant_id FROM visits WHERE user_id = ?');
    $stmt->execute([$uid]);
    return array_map('intval', array_column($stmt->fetchAll(), 'restaurant_id'));
}

function matches(array $restaurant, string $kind, string $target, array $visited): bool {
    return match ($kind) {
        'new' => !in_array((int)$restaurant['id'], $visited, true),
        'budget' => (int)$restaurant['price'] <= (int)$target,
        'walk' => (int)$restaurant['walking_minutes'] >= (int)$target,
        'category' => $restaurant['category'] === $target,
        'revisit' => in_array((int)$restaurant['id'], $visited, true),
        'any' => true,
        default => false,
    };
}

function ensureMissions(PDO $pdo, int $uid, array $all, array $visited, string $date): void {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM daily_missions WHERE user_id = ? AND mission_date = ?');
    $stmt->execute([$uid, $date]);
    if ((int)$stmt->fetchColumn() >= 3) return;

    $defs = [
        ['new', '', '新店開拓者', '探索一家還沒吃過的餐廳', 100],
        ['budget', '100', '百元美食挑戰', '吃一餐價格 100 元以下的美食', 70],
        ['walk', '10', '散步美食任務', '探索預估步行至少 10 分鐘的店家', 80],
        ['category', '麵食', '麵食探索家', '吃一餐麵食料理', 65],
        ['category', '飯類', '米飯愛好者', '吃一餐飯類料理', 65],
        ['category', '便當', '便當蒐集家', '吃一餐便當', 65],
        ['category', '輕食', '輕盈探索', '吃一餐輕食料理', 65],
        ['any', '', '今日美食日誌', '完成任意一家餐廳的用餐紀錄', 40],
    ];
    $eligible = [];
    foreach ($defs as $d) {
        foreach ($all as $r) {
            if (matches($r, $d[0], $d[1], $visited)) {
                $eligible[] = $d;
                break;
            }
        }
    }
    $seed = (int)sprintf('%u', crc32($date . '-' . $uid));
    $count = count($eligible);
    if (!$count) return;
    $offset = $seed % $count;
    $ordered = array_merge(array_slice($eligible, $offset), array_slice($eligible, 0, $offset));
    $ordered = array_slice($ordered, 0, 3);

    $stmt = $pdo->prepare('INSERT IGNORE INTO daily_missions (user_id, mission_date, slot, kind, target, title, description, bonus_xp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($ordered as $i => $d) {
        $stmt->execute([$uid, $date, $i + 1, $d[0], $d[1], $d[2], $d[3], $d[4]]);
    }
}

function currentWeekStart(): string {
    $ts = strtotime('monday this week');
    return date('Y-m-d', $ts ?: time());
}

function ensureWeeklyMissions(PDO $pdo, int $uid, string $weekStart): void {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM weekly_missions WHERE user_id = ? AND week_start = ?');
    $stmt->execute([$uid, $weekStart]);
    if ((int)$stmt->fetchColumn() >= 2) return;

    $defs = [
        [1, 'weekly_visits', 3, '本週美食打卡', '本週累積完成 3 次用餐探索紀錄', 150],
        [2, 'weekly_new', 2, '本週新店獵人', '本週解鎖 2 家從未吃過的餐廳', 200],
    ];
    $stmt = $pdo->prepare('INSERT IGNORE INTO weekly_missions (user_id, week_start, slot, kind, target_count, title, description, bonus_xp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($defs as $d) {
        $stmt->execute([$uid, $weekStart, $d[0], $d[1], $d[2], $d[3], $d[4], $d[5]]);
    }
}

function updateWeeklyMissions(PDO $pdo, int $uid, string $weekStart, bool $isFirstVisit): int {
    ensureWeeklyMissions($pdo, $uid, $weekStart);
    $stmt = $pdo->prepare('SELECT * FROM weekly_missions WHERE user_id = ? AND week_start = ? AND completed_at IS NULL FOR UPDATE');
    $stmt->execute([$uid, $weekStart]);
    $missions = $stmt->fetchAll();
    $bonusTotal = 0;

    foreach ($missions as $m) {
        $inc = 0;
        if ($m['kind'] === 'weekly_visits') $inc = 1;
        if ($m['kind'] === 'weekly_new' && $isFirstVisit) $inc = 1;
        if ($inc === 0) continue;

        $newProgress = min((int)$m['target_count'], (int)$m['progress_count'] + $inc);
        if ($newProgress >= (int)$m['target_count']) {
            $u = $pdo->prepare('UPDATE weekly_missions SET progress_count = ?, completed_at = NOW() WHERE id = ?');
            $u->execute([$newProgress, $m['id']]);
            $bonusTotal += (int)$m['bonus_xp'];
        } else {
            $u = $pdo->prepare('UPDATE weekly_missions SET progress_count = ? WHERE id = ?');
            $u->execute([$newProgress, $m['id']]);
        }
    }
    return $bonusTotal;
}

function badges(int $visits, int $unique, int $xp): array {
    return [
        ['name' => '初次探險', 'icon' => '🌱', 'earned' => $visits >= 1, 'progress' => min($visits, 1), 'goal' => 1],
        ['name' => '美食收藏家', 'icon' => '📖', 'earned' => $unique >= 5, 'progress' => min($unique, 5), 'goal' => 5],
        ['name' => '探索達人', 'icon' => '🏅', 'earned' => $visits >= 10, 'progress' => min($visits, 10), 'goal' => 10],
        ['name' => '校園老饕', 'icon' => '🍽️', 'earned' => $unique >= 12, 'progress' => min($unique, 12), 'goal' => 12],
        ['name' => '千分冒險家', 'icon' => '🏆', 'earned' => $xp >= 1000, 'progress' => min($xp, 1000), 'goal' => 1000],
        ['name' => '傳奇美食王', 'icon' => '👑', 'earned' => $xp >= 2500, 'progress' => min($xp, 2500), 'goal' => 2500],
    ];
}

function snapshot(PDO $pdo, array $user): array {
    $uid = (int)$user['id'];
    $date = date('Y-m-d');
    $weekStart = currentWeekStart();
    $all = restaurants($pdo, false);
    $visited = visitedIds($pdo, $uid);

    ensureMissions($pdo, $uid, $all, $visited, $date);
    ensureWeeklyMissions($pdo, $uid, $weekStart);

    $stmt = $pdo->prepare('SELECT id, slot, kind, target, title, description, bonus_xp, completed_at FROM daily_missions WHERE user_id = ? AND mission_date = ? ORDER BY slot');
    $stmt->execute([$uid, $date]);
    $missions = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT id, slot, kind, target_count, progress_count, title, description, bonus_xp, completed_at FROM weekly_missions WHERE user_id = ? AND week_start = ? ORDER BY slot');
    $stmt->execute([$uid, $weekStart]);
    $weekly = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT v.id, v.restaurant_id, v.visit_date, v.rating, v.note, v.xp_earned, r.name, r.category FROM visits v JOIN restaurants r ON r.id = v.restaurant_id WHERE v.user_id = ? ORDER BY v.created_at DESC, v.id DESC LIMIT 60');
    $stmt->execute([$uid]);
    $history = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT COUNT(*), COUNT(DISTINCT restaurant_id) FROM visits WHERE user_id = ?');
    $stmt->execute([$uid]);
    $stats = $stmt->fetch(PDO::FETCH_NUM);

    $stmt = $pdo->prepare('SELECT xp, username, display_name FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $uRow = $stmt->fetch();
    $xp = (int)$uRow['xp'];

    return [
        'date' => $date,
        'week_start' => $weekStart,
        'user' => [
            'id' => $uid,
            'username' => $uRow['username'],
            'display_name' => $uRow['display_name'],
            'is_guest' => empty($uRow['username']),
            'xp' => $xp,
            'level' => intdiv($xp, 250) + 1,
            'visits' => (int)$stats[0],
            'unique' => (int)$stats[1],
        ],
        'restaurants' => $all,
        'visited_ids' => $visited,
        'missions' => $missions,
        'weekly_missions' => $weekly,
        'history' => $history,
        'badges' => badges((int)$stats[0], (int)$stats[1], $xp),
    ];
}
