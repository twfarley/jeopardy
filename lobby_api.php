<?php
// Public list of games that are on right now (listed by their host, with recent activity). No answers, no host info beyond the name.
require_once __DIR__ . '/lib.php';
const ACTIVE_HOURS = 4;
$root = data_root() . '/games';
$out = [];
if (is_dir($root)) foreach (scandir($root) as $d) {
    if ($d[0] === '.' || !is_dir("$root/$d") || !is_file("$root/$d/game.json")) continue;
    $g = read_json("$root/$d/game.json", null); if (!$g) continue;
    if (isset($g['listed']) && !$g['listed']) continue;
    $sf = "$root/$d/state.json";
    $last = max((int)$g['created'], (int)(isset($g['activated']) ? $g['activated'] : 0), is_file($sf) ? (int)filemtime($sf) : 0);
    if (time() - $last > ACTIVE_HOURS * 3600) continue;
    $st = is_file($sf) ? read_json($sf, null) : null;
    $status = 'lobby';
    if ($st && !empty($st['final'])) $status = 'final'; elseif ($st && !empty($st['round'])) $status = 'playing';
    $out[] = ['code' => $g['id'], 'title' => $g['title'], 'host' => $g['host'], 'players' => $st ? count($st['players']) : 0, 'status' => $status, 'locked' => !empty($g['pw']), 'last' => $last];
}
usort($out, function ($a, $b) { return $b['last'] <=> $a['last']; });
out(['ok' => true, 'games' => array_map(function ($x) { unset($x['last']); return $x; }, array_slice($out, 0, 30))]);
