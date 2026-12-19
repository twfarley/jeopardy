<?php
// Put your real settings (API key, invite code, data folder) in config.local.php next to this file.
// That file is never part of the repo or the deploy, so updates can't overwrite it.
if (is_file(__DIR__ . '/config.local.php')) include __DIR__ . '/config.local.php';
// ---- Jeopardy Generator settings ----
// Optional: lets hosts "seed" categories from any topic using Claude. Leave blank to turn AI off
// (the bundled bank of real categories and hand-written categories still work).
// You can also set the ANTHROPIC_API_KEY environment variable instead of editing this file.
if (!defined('ANTHROPIC_API_KEY')) define('ANTHROPIC_API_KEY', getenv('ANTHROPIC_API_KEY') ?: '');
if (!defined('ANTHROPIC_MODEL')) define('ANTHROPIC_MODEL', getenv('JG_MODEL') ?: 'claude-sonnet-5-5');
if (!defined('ANTHROPIC_URL')) define('ANTHROPIC_URL', getenv('JG_ANTHROPIC_URL') ?: 'https://api.anthropic.com/v1/messages');
if (!defined('AI_DAILY_LIMIT')) define('AI_DAILY_LIMIT', 30);         // AI calls per host per day (keeps your API bill bounded)

// If set, new hosts must type this to create a host profile (stops strangers using your AI key).
if (!defined('SIGNUP_INVITE')) define('SIGNUP_INVITE', '');

if (!defined('MIN_CODE_LEN')) define('MIN_CODE_LEN', 6);            // minimum host code length
if (!defined('MAX_GAMES_PER_HOST')) define('MAX_GAMES_PER_HOST', 50);

// Where games are stored. Best: a folder ABOVE your public web folder, e.g. '/home/you/jg_data'.
// Default is ./data (protected by an auto-created .htaccess on Apache/cPanel).
if (!defined('JG_DATA_DIR')) define('JG_DATA_DIR', getenv('JG_DATA_DIR') ?: (__DIR__ . '/data'));
