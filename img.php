<?php
// Serves a photo uploaded to a game's clue. The data folder itself is closed to the web, so pictures come through here.
require_once __DIR__ . '/lib.php';
$g = strtoupper(isset($_GET['g']) ? (string)$_GET['g'] : ''); $f = isset($_GET['f']) ? (string)$_GET['f'] : '';
$d = game_dir($g);
if (!$d || !preg_match('/^[a-f0-9]{16}\.jpg$/', $f) || !is_file($d . '/img/' . $f)) { http_response_code(404); exit; }
header('Content-Type: image/jpeg'); header('Cache-Control: public, max-age=86400'); header('X-Content-Type-Options: nosniff');
readfile($d . '/img/' . $f);
