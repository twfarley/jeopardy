<?php
// Runs one live game. Every request carries g=<game code>. Players never receive answers;
// host actions need the host token from host_api.php (login).
require_once __DIR__ . '/lib.php';

const GATHER = 0.30;      // seconds to collect near-simultaneous buzzes before picking the fastest
const OPEN_DELAY = 1.2;   // seconds from "Open buzzers" until phones go live
const REOPEN_DELAY = 0.8;

$in = read_input();
$a = isset($in['a']) ? (string)$in['a'] : '';
$gid = strtoupper(isset($in['g']) ? (string)$in['g'] : '');
$now = microtime(true);
if ($a === 'time') out(['now' => $now]);
if ($a === 'state' && empty($in['t'])) {   // the most frequent request (every phone, every second): only check the game exists
    $gd = game_dir($gid);
    if (!$gd || !is_file($gd . '/game.json')) out(['error' => 'No game with that code.'], 404);
    $GAME = [];
} else {
    $GAME = load_game($gid);
    if (!$GAME) out(['error' => 'No game with that code.'], 404);
}
define('STATE_FILE', game_dir($gid) . '/state.json');
define('FINAL_FILE', game_dir($gid) . '/final.json');

function default_state() {
    return ['players' => [], 'settings' => ['penalty' => true, 'answerSecs' => 10, 'buzzSecs' => 20, 'sitOut' => true],
            'round' => 0, 'board' => null, 'used' => [], 'cur' => null, 'seq' => 0, 'final' => null, 'intro' => null];
}
function is_host($in) {
    global $GAME;
    if (empty($in['t']) || empty($GAME['slug'])) return false;
    $h = load_host($GAME['slug']);
    return $h && hash_equals(host_token($h), (string)(isset($in['t']) ? $in['t'] : ''));
}
function need_host($in) { if (!is_host($in)) out(['error' => 'Host only. Log in on the host page.'], 403); }
function find_player(array $s, $pid) { foreach ($s['players'] as $i => $p) if ($p['id'] === $pid) return $i; return null; }
// Clues can be tagged with the names of the people they are about ("about"); those players sit the clue out.
function is_subject(array $s, $pid, $about) {
    if (!$about || !is_array($about)) return false;
    $i = find_player($s, $pid); if ($i === null) return false;
    $toks = preg_split('/[^a-z]+/', strtolower($s['players'][$i]['name']), -1, PREG_SPLIT_NO_EMPTY);
    if (!empty($s['players'][$i]['tags']) && is_array($s['players'][$i]['tags'])) $toks = array_merge($toks, $s['players'][$i]['tags']);
    foreach ($about as $x) if (in_array(strtolower(trim($x)), $toks, true)) return true;
    return false;
}
function pname(array $s, $pid) { $i = $pid ? find_player($s, $pid) : null; return $i === null ? '' : $s['players'][$i]['name']; }

function resolve(&$s, $now) {
    $c =& $s['cur'];
    if (!$c || $c['stage'] !== 'open' || !$c['buzzes'] || $c['firstArr'] === null) return;
    if ($now < $c['firstArr'] + GATHER) return;
    usort($c['buzzes'], function ($a, $b) { return $a['t'] <=> $b['t']; });
    $c['who'] = $c['buzzes'][0]['pid'];
    $c['stage'] = 'answering';
    $c['answerStart'] = $now;
}
function final_view($s, $host) {
    $f = isset($s['final']) ? $s['final'] : null;
    if (!$f) return null;
    $v = ['stage' => $f['stage'], 'category' => $f['category'], 'secs' => $f['secs'], 'deadline' => $f['deadline'],
          'spot' => $f['spot'], 'showAnswer' => !empty($f['showAnswer']),
          'wagered' => array_map('strval', array_keys($f['wagers'])),
          'answered' => array_map('strval', array_keys($f['answered'])),
          'judged' => (object)$f['judged']];
    if ($f['stage'] !== 'wager') $v['clue'] = $f['clue'];
    if ($host || !empty($f['showAnswer'])) $v['answer'] = $f['answer'];
    if ($host) $v['wagers'] = (object)$f['wagers'];
    return $v;
}
function view($s, $host) {
    $cols = [];
    if ($s['board']) {
        foreach ($s['board']['cols'] as $ci => $col) {
            $tiles = [];
            for ($r = 0; $r < 5; $r++) {
                $it = isset($col['items'][$r]) ? $col['items'][$r] : null;
                $tiles[] = $it ? (['used' => !empty($s['used']["$ci-$r"])] + ($host && !empty($it['dd']) ? ['dd' => true] : [])) : null;
            }
            $cols[] = ['title' => (!$host && isset($s['intro']) && $s['intro'] !== null) ? '' : $col['title'], 'tiles' => $tiles];
        }
    }
    $cur = null;
    if ($s['cur']) {
        $c = $s['cur'];
        $buz = [];
        foreach ($c['buzzes'] as $b) $buz[] = ['pid' => $b['pid'], 'name' => pname($s, $b['pid']), 'ms' => (int)round(($b['t'] - $c['openAt']) * 1000)];
        $cur = ['id' => $c['id'], 'openN' => $c['openN'], 'col' => $c['col'], 'row' => $c['row'], 'value' => $c['value'],
            'title' => $c['title'], 'clue' => $c['clue'], 'stage' => $c['stage'],
            'openAt' => $c['openAt'], 'openUntil' => $c['openUntil'], 'answerStart' => $c['answerStart'],
            'who' => $c['who'], 'whoName' => pname($s, $c['who']), 'tried' => $c['tried'], 'buzzers' => $buz,
            'result' => $c['result'], 'winnerName' => pname($s, $c['winner']),
            'img' => (!empty($c['img']) && !(!empty($c['dd']) && $c['stage'] === 'ddwager')) ? img_src($GLOBALS['gid'], $c['img']) : '',
            'dd' => !empty($c['dd']), 'ddPid' => isset($c['ddPid']) ? $c['ddPid'] : null, 'ddName' => pname($s, isset($c['ddPid']) ? $c['ddPid'] : null), 'wager' => isset($c['wager']) ? $c['wager'] : 0];
        if (!empty($c['dd']) && $c['stage'] === 'ddwager') $cur['clue'] = '';
        if ($host || $c['stage'] === 'revealed') $cur['answer'] = $c['answer'];
    }
    $players = [];
    foreach ($s['players'] as $p) $players[] = ['id' => $p['id'], 'name' => $p['name'], 'score' => $p['score'], 'tags' => isset($p['tags']) ? $p['tags'] : []];
    $intro = null;
    if (isset($s['intro']) && $s['intro'] !== null && $s['board']) {   // category review: only the step being shown is revealed
        $i = (int)$s['intro']; $n = count($s['board']['cols']);
        $intro = ['step' => $i, 'total' => $n, 'text' => $i === 0 ? $s['board']['name'] : $s['board']['cols'][$i - 1]['title']];
    }
    return ['intro' => $intro, 'now' => microtime(true), 'settings' => $s['settings'], 'round' => $s['round'],
            'roundName' => isset($s['board']['name']) ? $s['board']['name'] : '', 'values' => isset($s['board']['values']) ? $s['board']['values'] : [],
            'lobby' => !$s['round'], 'players' => $players, 'cols' => $cols, 'cur' => $cur, 'final' => final_view($s, $host)];
}

switch ($a) {

case 'gameInfo':
    out(['ok' => true, 'title' => $GAME['title'], 'date' => $GAME['date'], 'host' => $GAME['host'], 'id' => $gid, 'locked' => !empty($GAME['pw'])]);

case 'join': {
    $name = clean_text(isset($in['name']) ? $in['name'] : '', 24);
    if ($name === '') out(['error' => 'Please enter a name'], 400);
    if (!empty($GAME['pw'])) {   // password-protected game: wrong guesses are throttled per device address and game
        $tk = 'pw|' . client_ip() . '|' . $gid;
        if (throttle_hit($tk, 8, 600)) out(['error' => 'Too many wrong passwords. Wait a few minutes.', 'needPw' => true], 429);
        if (!hash_equals((string)$GAME['pw'], (string)(isset($in['pw']) ? $in['pw'] : ''))) { throttle_fail($tk, 600); out(['error' => 'This game needs the right password.', 'needPw' => true], 403); }
    }
    $res = mutate(STATE_FILE, default_state(), function (&$s) use ($name) {
        foreach ($s['players'] as $p) if (mb_strtolower($p['name']) === mb_strtolower($name)) return ['pid' => $p['id'], 'name' => $p['name']];
        if (count($s['players']) >= 30) return ['error' => 'Game is full'];
        $pid = bin2hex(random_bytes(4));
        $s['players'][] = ['id' => $pid, 'name' => $name, 'score' => 0];
        return ['pid' => $pid, 'name' => $name];
    });
    out($res);
}

case 'state': {
    $host = is_host($in);
    $v = mutate(STATE_FILE, default_state(), function (&$s) use ($now, $host) { resolve($s, $now); return view($s, $host); });
    $v['now'] = microtime(true);
    $v['isHost'] = $host;
    out($v);
}

case 'buzz': {
    $pid = (string)(isset($in['pid']) ? $in['pid'] : ''); $ts = (float)(isset($in['ts']) ? $in['ts'] : 0);
    $res = mutate(STATE_FILE, default_state(), function (&$s) use ($pid, $ts, $now) {
        resolve($s, $now);
        $c =& $s['cur'];
        if (!$c || find_player($s, $pid) === null) return ['ok' => false, 'why' => 'none'];
        if (!empty($c['dd']) || !in_array($c['stage'], ['open', 'answering'], true)) return ['ok' => false, 'why' => 'closed'];
        $t = ($ts > 0 && $ts <= $now + 0.25 && $ts >= $now - 2.5) ? $ts : $now;
        if ($t < $c['openAt'] - 0.03) return ['ok' => false, 'why' => 'early'];
        if ($now > $c['openUntil'] + 0.5) return ['ok' => false, 'why' => 'late'];
        if (in_array($pid, $c['tried'], true)) return ['ok' => false, 'why' => 'tried'];
        if ((!isset($s['settings']['sitOut']) || $s['settings']['sitOut']) && is_subject($s, $pid, isset($c['about']) ? $c['about'] : null)) return ['ok' => false, 'why' => 'subject'];
        foreach ($c['buzzes'] as $b) if ($b['pid'] === $pid) return ['ok' => true, 'dup' => true];
        $c['buzzes'][] = ['pid' => $pid, 't' => max($t, $c['openAt']), 'arr' => $now];
        if ($c['stage'] === 'open' && $c['firstArr'] === null) $c['firstArr'] = $now;
        usort($c['buzzes'], function ($x, $y) { return $x['t'] <=> $y['t']; });
        return ['ok' => true];
    });
    out($res);
}

// ---------- Final Jeopardy (players) ----------
case 'finalWager': {
    $pid = (string)(isset($in['pid']) ? $in['pid'] : ''); $amt = (int)(isset($in['amount']) ? $in['amount'] : 0);
    $res = mutate(STATE_FILE, default_state(), function (&$s) use ($pid, $amt) {
        if (empty($s['final']) || $s['final']['stage'] !== 'wager') return ['ok' => false, 'why' => 'closed'];
        $i = find_player($s, $pid); if ($i === null) return ['ok' => false, 'why' => 'none'];
        $max = max(0, (int)$s['players'][$i]['score']);
        $x = max(0, min($max, $amt));
        $s['final']['wagers'][$pid] = $x;
        return ['ok' => true, 'amount' => $x, 'max' => $max];
    });
    out($res);
}

case 'finalAnswer': {
    $pid = (string)(isset($in['pid']) ? $in['pid'] : ''); $text = clean_text(isset($in['text']) ? $in['text'] : '', 120); $img = (string)(isset($in['img']) ? $in['img'] : '');
    if ($img !== '') {
        $pre = 'data:image/png;base64,';
        if (strlen($img) > 400000 || strpos($img, $pre) !== 0) $img = '';
        else { $b = substr($img, strlen($pre)); if (strlen($b) !== strspn($b, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=')) $img = ''; }
    }
    $st = mutate(STATE_FILE, default_state(), function (&$s) use ($pid, $now) {
        $f = isset($s['final']) ? $s['final'] : null;
        if (!$f || !in_array($f['stage'], ['clue', 'judging'], true)) return 'closed';
        if ($now > $f['deadline'] + 4) return 'late';
        if (find_player($s, $pid) === null) return 'none';
        $s['final']['answered'][$pid] = true;
        return 'ok';
    });
    if ($st !== 'ok') out(['ok' => false, 'why' => $st]);
    mutate(FINAL_FILE, ['answers' => []], function (&$d) use ($pid, $text, $img, $now) { $d['answers'][$pid] = ['text' => $text, 'img' => $img, 't' => $now]; });
    out(['ok' => true]);
}

case 'finalView': {   // the one answer the host chose to show on the board
    $s = mutate(STATE_FILE, default_state(), function (&$s) { return $s; });
    $f = isset($s['final']) ? $s['final'] : null;
    $spot = $f ? $f['spot'] : null;
    if (!$spot) out(['spot' => null]);
    $d = mutate(FINAL_FILE, ['answers' => []], function (&$d) { return $d; });
    $x = isset($d['answers'][$spot]) ? $d['answers'][$spot] : ['text' => '', 'img' => ''];
    out(['spot' => $spot, 'name' => pname($s, $spot), 'wager' => (int)(isset($f['wagers'][$spot]) ? $f['wagers'][$spot] : 0), 'text' => $x['text'], 'img' => $x['img']]);
}

// ---------- host only ----------
default:
    need_host($in);
    switch ($a) {

    case 'hostInfo':
        $hasAbout = false;
        foreach ($GAME['rounds'] as $r) foreach ($r['cols'] as $c) foreach ($c['items'] as $it) if (!empty($it['about'])) $hasAbout = true;
        out(['ok' => true, 'title' => $GAME['title'], 'date' => $GAME['date'], 'final' => $GAME['final'], 'hasAbout' => $hasAbout,
             'pw' => isset($GAME['pw']) ? $GAME['pw'] : '', 'listed' => !isset($GAME['listed']) || !empty($GAME['listed']),
             'rounds' => array_map(function ($r) { return $r['name']; }, $GAME['rounds']),
             'game' => array_map(function ($r) { return ['name' => $r['name'], 'values' => $r['values'], 'cols' => $r['cols']]; }, $GAME['rounds'])]);

    case 'uploadImg': {   // a photo for a clue: the browser sends a downsized JPEG as a data URL
        $d = (string)(isset($in['data']) ? $in['data'] : ''); $pre = 'data:image/jpeg;base64,';
        if (strpos($d, $pre) !== 0 || strlen($d) > 600000) out(['error' => 'That photo is too big or not a JPEG.'], 400);
        $raw = base64_decode(substr($d, strlen($pre)), true);
        if ($raw === false || substr($raw, 0, 3) !== "\xFF\xD8\xFF") out(['error' => 'That is not a JPEG photo.'], 400);
        $dir = game_dir($gid) . '/img';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        if (count(glob($dir . '/*.jpg')) >= 60) out(['error' => 'This game already has 60 uploaded photos.'], 400);
        $name = bin2hex(random_bytes(8)) . '.jpg';
        file_put_contents($dir . '/' . $name, $raw);
        out(['ok' => true, 'ref' => 'up:' . $name]);
    }

    case 'editClue': {   // fix a clue's wording; updates the saved game and the live board copy
        $r = (int)(isset($in['round']) ? $in['round'] : 0) - 1;
        $col = (int)(isset($in['col']) ? $in['col'] : -1); $row = (int)(isset($in['row']) ? $in['row'] : -1);
        $clue = clean_text(isset($in['clue']) ? $in['clue'] : '', 400); $ans = clean_text(isset($in['answer']) ? $in['answer'] : '', 120); $dd = !empty($in['dd']); $img = clean_img(isset($in['img']) ? $in['img'] : '');
        if ($clue === '' || $ans === '') out(['error' => 'Both the clue and the answer are needed.'], 400);
        $gf = game_dir($gid) . '/game.json';
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($r, $col, $row, $clue, $ans, $dd, $img, $gf) {
            if ($s['cur'] && $s['round'] === $r + 1 && $s['cur']['col'] === $col && $s['cur']['row'] === $row && $s['cur']['stage'] !== 'clue')
                return ['error' => 'Finish this clue before editing it.'];
            $g = read_json($gf, null);
            if (!$g || !isset($g['rounds'][$r]['cols'][$col]['items'][$row])) return ['error' => 'No such clue.'];
            $g['rounds'][$r]['cols'][$col]['items'][$row]['clue'] = $clue;
            $g['rounds'][$r]['cols'][$col]['items'][$row]['answer'] = $ans;
            if ($dd) $g['rounds'][$r]['cols'][$col]['items'][$row]['dd'] = true; else unset($g['rounds'][$r]['cols'][$col]['items'][$row]['dd']);
            if ($img !== '') $g['rounds'][$r]['cols'][$col]['items'][$row]['img'] = $img; else unset($g['rounds'][$r]['cols'][$col]['items'][$row]['img']);
            file_put_contents($gf, json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            if ($s['round'] === $r + 1 && isset($s['board']['cols'][$col]['items'][$row])) {
                $s['board']['cols'][$col]['items'][$row]['clue'] = $clue;
                $s['board']['cols'][$col]['items'][$row]['answer'] = $ans;
                if ($dd) $s['board']['cols'][$col]['items'][$row]['dd'] = true; else unset($s['board']['cols'][$col]['items'][$row]['dd']);
                if ($img !== '') $s['board']['cols'][$col]['items'][$row]['img'] = $img; else unset($s['board']['cols'][$col]['items'][$row]['img']);
                if ($s['cur'] && $s['cur']['col'] === $col && $s['cur']['row'] === $row) { $s['cur']['clue'] = $clue; $s['cur']['answer'] = $ans; $s['cur']['img'] = $img; }
            }
            return ['ok' => true];
        });
        out($res);
    }

    case 'setListed': {   // show or hide this game in the main page's "happening now" list
        $on = !empty($in['on']); $gf = game_dir($gid) . '/game.json';
        mutate(STATE_FILE, default_state(), function (&$s) use ($on, $gf) {
            $g = read_json($gf, null); if (!$g) return;
            $g['listed'] = $on; if ($on) $g['activated'] = time();
            file_put_contents($gf, json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        });
        @unlink(data_root() . '/lobby_cache.json');
        out(['ok' => true, 'listed' => $on]);
    }

    case 'shuffleDD': {   // re-place the Daily Doubles of a round that is not on the board right now
        $r = (int)(isset($in['round']) ? $in['round'] : 0) - 1;
        if (!isset($GAME['rounds'][$r])) out(['error' => 'bad round'], 400);
        $gf = game_dir($gid) . '/game.json';
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($r, $gf) {
            if ($s['round'] === $r + 1) return ['error' => 'Not while this round is on the board.'];
            $g = read_json($gf, null); if (!$g) return ['error' => 'Game not found.'];
            place_dd($g['rounds'], $r);
            file_put_contents($gf, json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            return ['ok' => true];
        });
        out($res);
    }

    case 'startRound': {
        $r = (int)(isset($in['round']) ? $in['round'] : 0);
        if ($r < 1 || $r > count($GAME['rounds'])) out(['error' => 'bad round'], 400);
        $rd = $GAME['rounds'][$r - 1];
        $board = ['name' => $rd['name'], 'values' => $rd['values'], 'cols' => $rd['cols']];
        mutate(STATE_FILE, default_state(), function (&$s) use ($r, $board) {
            $s['round'] = $r; $s['board'] = $board; $s['used'] = []; $s['cur'] = null; $s['final'] = null; $s['intro'] = 0;
        });
        out(['ok' => true]);
    }

    case 'pick': {
        $col = (int)(isset($in['col']) ? $in['col'] : -1); $row = (int)(isset($in['row']) ? $in['row'] : -1);
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($col, $row) {
            if (!$s['board'] || $s['cur']) return ['error' => 'Close the current clue first'];
            if (isset($s['intro']) && $s['intro'] !== null) return ['error' => 'Finish the category review first (Next ▶).'];
            $it = isset($s['board']['cols'][$col]['items'][$row]) ? $s['board']['cols'][$col]['items'][$row] : null;
            if (!$it || !empty($s['used']["$col-$row"])) return ['error' => 'Tile unavailable'];
            $s['cur'] = ['id' => ++$s['seq'], 'openN' => 0, 'col' => $col, 'row' => $row,
                'value' => $s['board']['values'][$row], 'title' => $s['board']['cols'][$col]['title'],
                'clue' => $it['clue'], 'answer' => $it['answer'], 'about' => (isset($it['about']) && is_array($it['about'])) ? $it['about'] : [], 'img' => isset($it['img']) ? $it['img'] : '', 'stage' => 'clue',
                'openAt' => 0, 'openUntil' => 0, 'firstArr' => null, 'buzzes' => [], 'who' => null,
                'tried' => [], 'answerStart' => 0, 'result' => null, 'winner' => null];
            if (!empty($it['dd'])) { $s['cur']['dd'] = true; $s['cur']['ddPid'] = null; $s['cur']['wager'] = 0; $s['cur']['stage'] = 'ddwager'; }
            return ['ok' => true];
        });
        out($res);
    }

    case 'introNext':
    case 'introSkip':
        mutate(STATE_FILE, default_state(), function (&$s) use ($a) {
            if (!isset($s['intro']) || $s['intro'] === null || !$s['board']) return;
            $s['intro'] = ($a === 'introSkip' || $s['intro'] + 1 > count($s['board']['cols'])) ? null : $s['intro'] + 1;
        });
        out(['ok' => true]);

    case 'ddSet': {   // Daily Double: host picks the player and enters their wager
        $pid = (string)(isset($in['pid']) ? $in['pid'] : ''); $w = (int)(isset($in['wager']) ? $in['wager'] : 0);
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($pid, $w) {
            $c =& $s['cur'];
            if (!$c || empty($c['dd']) || $c['stage'] !== 'ddwager') return ['error' => 'No Daily Double waiting for a wager.'];
            $i = find_player($s, $pid); if ($i === null) return ['error' => 'Pick the player who chose it.'];
            $top = (int)end($s['board']['values']);
            $max = max((int)$s['players'][$i]['score'], $top);
            if ($w < 5 || $w > $max) return ['error' => 'Wager must be between $5 and $' . $max . '.'];
            $c['ddPid'] = $pid; $c['wager'] = $w; $c['stage'] = 'clue';
            return ['ok' => true];
        });
        out($res);
    }

    case 'open': {
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($now) {
            $c =& $s['cur'];
            if (!$c || !in_array($c['stage'], ['clue', 'open'], true)) return ['error' => 'Nothing to open'];
            if (!empty($c['dd'])) { $c['stage'] = 'answering'; $c['who'] = $c['ddPid']; $c['answerStart'] = $now; return ['ok' => true]; }
            $c['stage'] = 'open'; $c['openAt'] = $now + OPEN_DELAY;
            $c['openUntil'] = $c['openAt'] + (int)$s['settings']['buzzSecs'];
            $c['buzzes'] = []; $c['firstArr'] = null; $c['who'] = null; $c['openN']++;
            return ['ok' => true];
        });
        out($res);
    }

    case 'judge': {
        $right = ((isset($in['result']) ? $in['result'] : '') === 'right');
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($right, $now) {
            resolve($s, $now);
            $c =& $s['cur'];
            if (!$c || $c['stage'] !== 'answering' || !$c['who']) return ['error' => 'Nobody is answering'];
            $i = find_player($s, $c['who']);
            if (!empty($c['dd'])) {   // Daily Double: the wager is won or lost no matter what the penalty setting says
                if ($i !== null) $s['players'][$i]['score'] += $right ? $c['wager'] : -$c['wager'];
                $c['stage'] = 'revealed'; $c['result'] = $right ? 'right' : 'nobody'; $c['winner'] = $right ? $c['who'] : null; $c['ddWrong'] = !$right;
                $s['used']["{$c['col']}-{$c['row']}"] = true;
                return ['ok' => true];
            }
            if ($right) {
                if ($i !== null) $s['players'][$i]['score'] += $c['value'];
                $c['stage'] = 'revealed'; $c['result'] = 'right'; $c['winner'] = $c['who'];
                $s['used']["{$c['col']}-{$c['row']}"] = true;
                return ['ok' => true];
            }
            if ($i !== null && $s['settings']['penalty']) $s['players'][$i]['score'] -= $c['value'];
            $c['tried'][] = $c['who'];
            usort($c['buzzes'], function ($x, $y) { return $x['t'] <=> $y['t']; });
            foreach ($c['buzzes'] as $b) {
                if (!in_array($b['pid'], $c['tried'], true)) { $c['who'] = $b['pid']; $c['answerStart'] = $now; return ['ok' => true]; }
            }
            if (count($c['tried']) >= count($s['players'])) {
                $c['stage'] = 'revealed'; $c['result'] = 'nobody'; $c['who'] = null;
                $s['used']["{$c['col']}-{$c['row']}"] = true;
                return ['ok' => true];
            }
            $c['stage'] = 'open'; $c['openAt'] = $now + REOPEN_DELAY;
            $c['openUntil'] = $c['openAt'] + (int)$s['settings']['buzzSecs'];
            $c['buzzes'] = []; $c['firstArr'] = null; $c['who'] = null; $c['openN']++;
            return ['ok' => true];
        });
        out($res);
    }

    case 'reveal':
        mutate(STATE_FILE, default_state(), function (&$s) {
            $c =& $s['cur'];
            if (!$c) return;
            if ($c['stage'] !== 'revealed') { $c['stage'] = 'revealed'; $c['result'] = 'nobody'; $c['who'] = null; }
            $s['used']["{$c['col']}-{$c['row']}"] = true;
        });
        out(['ok' => true]);

    case 'close':
        mutate(STATE_FILE, default_state(), function (&$s) {
            if ($s['cur'] && $s['cur']['stage'] === 'revealed') $s['used']["{$s['cur']['col']}-{$s['cur']['row']}"] = true;
            $s['cur'] = null;
        });
        out(['ok' => true]);

    case 'adjust': {
        $pid = (string)(isset($in['pid']) ? $in['pid'] : ''); $d = (int)(isset($in['delta']) ? $in['delta'] : 0);
        mutate(STATE_FILE, default_state(), function (&$s) use ($pid, $d) { $i = find_player($s, $pid); if ($i !== null) $s['players'][$i]['score'] += $d; });
        out(['ok' => true]);
    }

    case 'settings':
        mutate(STATE_FILE, default_state(), function (&$s) use ($in) {
            if (isset($in['penalty'])) $s['settings']['penalty'] = (bool)$in['penalty'];
            if (isset($in['sitOut'])) $s['settings']['sitOut'] = (bool)$in['sitOut'];
            if (isset($in['answerSecs'])) $s['settings']['answerSecs'] = max(3, min(60, (int)$in['answerSecs']));
            if (isset($in['buzzSecs'])) $s['settings']['buzzSecs'] = max(3, min(60, (int)$in['buzzSecs']));
        });
        out(['ok' => true]);

    case 'renamePlayer': {
        $pid = (string)(isset($in['pid']) ? $in['pid'] : ''); $name = clean_text(isset($in['name']) ? $in['name'] : '', 24);
        if ($name === '') out(['error' => 'Name can\'t be empty'], 400);
        $tags = null;
        if (isset($in['tags'])) { $tags = array_slice(array_values(array_unique(preg_split('/[^a-z]+/', strtolower((string)$in['tags']), -1, PREG_SPLIT_NO_EMPTY))), 0, 8); }
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($pid, $name, $tags) {
            $i = find_player($s, $pid); if ($i === null) return ['error' => 'Player not found'];
            foreach ($s['players'] as $j => $p) if ($j !== $i && mb_strtolower($p['name']) === mb_strtolower($name)) return ['error' => 'Another player already has that name'];
            $s['players'][$i]['name'] = $name;
            if ($tags !== null) $s['players'][$i]['tags'] = $tags;
            return ['ok' => true];
        });
        out($res);
    }

    case 'removePlayer': {
        $pid = (string)(isset($in['pid']) ? $in['pid'] : '');
        mutate(STATE_FILE, default_state(), function (&$s) use ($pid) {
            $s['players'] = array_values(array_filter($s['players'], function ($p) use ($pid) { return $p['id'] !== $pid; }));
        });
        out(['ok' => true]);
    }

    case 'resetScores':
        mutate(STATE_FILE, default_state(), function (&$s) { foreach ($s['players'] as &$p) $p['score'] = 0; });
        out(['ok' => true]);

    case 'resetAll':   // start this game over: players rejoin, board cleared (the game's questions stay)
        mutate(STATE_FILE, default_state(), function (&$s) { $s = default_state(); });
        mutate(FINAL_FILE, ['answers' => []], function (&$d) { $d = ['answers' => []]; });
        out(['ok' => true]);

    // ---------- Final Jeopardy (host) ----------
    case 'finalStart': {
        $secs = max(15, min(180, (int)(isset($in['secs']) ? $in['secs'] : 45)));
        $F = $GAME['final'];
        mutate(FINAL_FILE, ['answers' => []], function (&$d) { $d = ['answers' => []]; });
        mutate(STATE_FILE, default_state(), function (&$s) use ($F, $secs) {
            $s['cur'] = null;
            $s['final'] = ['stage' => 'wager', 'category' => $F['category'], 'clue' => $F['clue'], 'answer' => $F['answer'], 'secs' => $secs, 'deadline' => 0,
                           'wagers' => [], 'answered' => [], 'judged' => [], 'spot' => null, 'showAnswer' => false];
        });
        out(['ok' => true]);
    }

    case 'finalClue':
        mutate(STATE_FILE, default_state(), function (&$s) use ($now) {
            if (empty($s['final']) || $s['final']['stage'] !== 'wager') return;
            $s['final']['stage'] = 'clue'; $s['final']['deadline'] = $now + 1.5 + (int)$s['final']['secs'];
        });
        out(['ok' => true]);

    case 'finalJudging':
        mutate(STATE_FILE, default_state(), function (&$s) { if (!empty($s['final'])) $s['final']['stage'] = 'judging'; });
        out(['ok' => true]);

    case 'finalShow': {
        $pid = (string)(isset($in['pid']) ? $in['pid'] : '');
        mutate(STATE_FILE, default_state(), function (&$s) use ($pid) { if (!empty($s['final'])) $s['final']['spot'] = ($pid !== '' ? $pid : null); });
        out(['ok' => true]);
    }

    case 'finalReveal':
        mutate(STATE_FILE, default_state(), function (&$s) { if (!empty($s['final'])) $s['final']['showAnswer'] = true; });
        out(['ok' => true]);

    case 'finalJudge': {
        $pid = (string)(isset($in['pid']) ? $in['pid'] : ''); $v = (string)(isset($in['result']) ? $in['result'] : '');
        $res = mutate(STATE_FILE, default_state(), function (&$s) use ($pid, $v) {
            if (empty($s['final'])) return ['error' => 'No Final Jeopardy running'];
            $i = find_player($s, $pid); if ($i === null) return ['error' => 'Player not found'];
            $w = (int)(isset($s['final']['wagers'][$pid]) ? $s['final']['wagers'][$pid] : 0);
            $prev = isset($s['final']['judged'][$pid]) ? $s['final']['judged'][$pid] : null;
            if ($prev === 'right') $s['players'][$i]['score'] -= $w; elseif ($prev === 'wrong') $s['players'][$i]['score'] += $w;
            if ($v === 'right') { $s['players'][$i]['score'] += $w; $s['final']['judged'][$pid] = 'right'; }
            elseif ($v === 'wrong') { $s['players'][$i]['score'] -= $w; $s['final']['judged'][$pid] = 'wrong'; }
            else unset($s['final']['judged'][$pid]);
            return ['ok' => true];
        });
        out($res);
    }

    case 'finalAll': {
        $d = mutate(FINAL_FILE, ['answers' => []], function (&$d) { return $d; });
        out(['answers' => (object)$d['answers']]);
    }

    case 'finalCancel':
        mutate(STATE_FILE, default_state(), function (&$s) { $s['final'] = null; });
        out(['ok' => true]);

    default:
        out(['error' => 'unknown action'], 400);
    }
}
