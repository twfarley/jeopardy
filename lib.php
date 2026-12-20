<?php
// Shared helpers for api.php (running games) and host_api.php (accounts, wizard, question bank).
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($d, $code = 200) { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function clean_text($s, $max) {
    $s = trim(strip_tags((string)$s));
    $s = preg_replace('/\s+/u', ' ', $s);
    return mb_substr($s, 0, $max);
}
function ensure_dir($d) {
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return is_dir($d);
}
function data_root() {
    static $ok = false;
    if (!$ok) {
        ensure_dir(JG_DATA_DIR);
        if (!is_file(JG_DATA_DIR . '/.htaccess'))
            @file_put_contents(JG_DATA_DIR . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
        if (!is_file(JG_DATA_DIR . '/index.html')) @file_put_contents(JG_DATA_DIR . '/index.html', '');
        $ok = true;
    }
    return JG_DATA_DIR;
}
function mutate($file, $default, $fn) {
    data_root();
    ensure_dir(dirname($file));
    $fh = @fopen($file, 'c+');
    if (!$fh) out(['error' => 'Cannot write to the data folder. Set its permissions to 755 or 775.'], 500);
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
    if (!is_array($data)) $data = $default;
    $res = $fn($data);
    $new = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($new !== $raw) { ftruncate($fh, 0); rewind($fh); fwrite($fh, $new); fflush($fh); }
    flock($fh, LOCK_UN); fclose($fh);
    return $res;
}
function read_json($file, $default = null) {
    if (!is_file($file)) return $default;
    $d = json_decode((string)file_get_contents($file), true);
    return is_array($d) ? $d : $default;
}
function secret() {
    static $cached = null; if ($cached !== null) return $cached;
    $f = data_root() . '/secret.key';
    if (!is_file($f)) @file_put_contents($f, bin2hex(random_bytes(32)));
    return $cached = trim((string)file_get_contents($f));
}
function slugify($name) {
    $s = strtolower(trim($name));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}
function host_file($slug) { return data_root() . '/hosts/' . $slug . '.json'; }
function load_host($slug) {
    if (!preg_match('/^[a-z0-9-]{1,40}$/', (string)$slug)) return null;
    return read_json(host_file($slug), null);
}
function host_token($h) { return hash_hmac('sha256', $h['slug'] . '|' . $h['hash'], secret()); }

function game_dir($gid) {
    if (!preg_match('/^[A-Z0-9]{5}$/', (string)$gid)) return null;
    return data_root() . '/games/' . $gid . '-' . substr(hash_hmac('sha256', $gid, secret()), 0, 12);
}
// A clue picture is an https link, or "up:<16 hex>.jpg" for a photo uploaded to this game (served by img.php).
function clean_img($v, $allowUp = true) {
    $v = trim((string)$v);
    if ($v === '') return '';
    if (strlen($v) <= 400 && strpos($v, 'https://') === 0 && !preg_match('/[\s"\'<>\\\\]/', $v) && filter_var($v, FILTER_VALIDATE_URL)) return $v;
    if ($allowUp && preg_match('/^up:[a-f0-9]{16}\.jpg$/', $v)) return $v;
    return '';
}
function img_src($gid, $v) { return strpos((string)$v, 'up:') === 0 ? 'img.php?g=' . $gid . '&f=' . substr($v, 3) : (string)$v; }
function load_game($gid) {
    $d = game_dir($gid);
    return $d ? read_json($d . '/game.json', null) : null;
}
// Throttle failed attempts per key (e.g. an IP) so codes can't be guessed.
function throttle_hit($key, $max, $window) {
    $f = data_root() . '/throttle/' . md5($key) . '.json';
    return mutate($f, ['n' => 0, 't' => 0], function (&$d) use ($max, $window) {
        if (time() - $d['t'] > $window) { $d['n'] = 0; $d['t'] = time(); }
        return $d['n'] >= $max;      // true = blocked
    });
}
function throttle_fail($key, $window) {
    $f = data_root() . '/throttle/' . md5($key) . '.json';
    mutate($f, ['n' => 0, 't' => 0], function (&$d) use ($window) {
        if (time() - $d['t'] > $window) { $d['n'] = 0; $d['t'] = time(); }
        $d['n']++;
    });
}
function client_ip() { return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'x'; }
function read_input() {
    $in = json_decode(file_get_contents('php://input'), true);
    return is_array($in) ? $in : [];
}

// Daily Doubles: 1 in the first board, 2 in each later one, in different categories, never on the top row.
function place_dd(array &$rounds, $only = null) {
    $weights = [0, 1, 2, 3, 3];
    foreach ($rounds as $ri => &$rd) {
        if ($only !== null && $only !== $ri) continue;
        foreach ($rd['cols'] as &$c) foreach ($c['items'] as &$it) unset($it['dd']);
        unset($c, $it);
        $n = min($ri === 0 ? 1 : 2, count($rd['cols']));
        $cols = range(0, count($rd['cols']) - 1); shuffle($cols);
        foreach (array_slice($cols, 0, $n) as $ci) {
            $pool = [];
            foreach ($weights as $row => $w) if ($w && isset($rd['cols'][$ci]['items'][$row])) for ($k = 0; $k < $w; $k++) $pool[] = $row;
            if (!$pool) continue;
            $rd['cols'][$ci]['items'][$pool[random_int(0, count($pool) - 1)]]['dd'] = true;
        }
    }
}
