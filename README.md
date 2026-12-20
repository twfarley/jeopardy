# Jeopardy Generator

A shared PHP site where anyone can create a Jeopardy game (two rounds + Final Jeopardy), then run it with
phones as buzzers. No database. Needs PHP 7.0+ with curl (curl only for AI seeding).

## For hosts
1. Open `host.html`. First time: **I'm new** -> pick a host name and a host code (min 6 characters). There is no reset.
2. **New game**: title, date, then pick 6 categories per round (suggestions, topic search, AI-written, or your own) and a Final Jeopardy.
3. Run it from **Host console**. Players join at `play.html?g=CODE` (the 5-character game code); put `board.html?g=CODE` on the big screen.
4. Your games list (host.html) is only visible after logging in with your host name + code.

## Install
1. Upload everything to a folder on your PHP host (e.g. `public_html/jeopardy/`).
2. Edit `config.php`:
   - `ANTHROPIC_API_KEY` (optional) turns on "make categories about this topic". Cost is a few cents per generation; `AI_DAILY_LIMIT` caps each host.
   - `SIGNUP_INVITE` (optional) requires an invite code to create host profiles. Set this if you use an API key on a public site.
   - `JG_DATA_DIR` (recommended): a folder ABOVE your public web root, e.g. `/home/you/jg_data`. Default `./data` relies on the auto-created `.htaccess` (Apache/cPanel). On nginx, block `/data/` yourself.
3. After the first login, confirm `https://yoursite/jeopardy/data/secret.key` returns 403/404.

## Security notes
- Players only ever receive clues the host has opened; answers are sent only to the host console and revealed on the board by the host.
- Host actions need a token derived from the host's password hash and a server secret. Wrong codes are throttled (5 tries per host, 20 per IP).
- Game folders are named with an unguessable suffix. Passwords are stored with `password_hash`.

## Question bank
`bank/bank.json` (the source; `tools/shard_bank.py` splits it into the small `bank/sNN.json` files and `bank/finals.json` that the site actually reads) holds ~4,500 categories and ~700 Final Jeopardy clues built from the J! Archive dataset
(https://github.com/jwolle1/jeopardy_clue_dataset) with `tools/build_bank.py`. The clues belong to Jeopardy Productions / Sony;
the site is intended for private, non-commercial family and friends use.

## Clue pictures
A clue can carry a picture: paste an https link in the wizard, or in the host console edit panel paste a link or upload a photo (shrunk in the browser, stored under the game's data folder, served by `img.php`). The J! Archive dataset has no images; its picture-dependent clues are filtered out of the bank by `tools/build_bank.py`.

## Files
`host.html` host login, game list, new-game wizard - `console.html` live host console - `board.html` big screen - `play.html` phone buzzer
`api.php` live game engine - `host_api.php` accounts, bank, AI, game creation - `lib.php` shared helpers - `config.php` settings

## One system at /jeopardy

`index.html` is the landing page (Play / Host / Create). The Thanksgiving 2026 family game is `examples/thanksgiving-2026.json`: log in as a host and use **Import game file**.

### Deploy with cPanel Git Version Control
1. Push this repo to GitHub, then in cPanel > Git Version Control > Create, clone it.
2. Click **Deploy HEAD Commit**. `.cpanel.yml` copies the app into `~/public_html/jeopardy/`.
3. Once, on the server, create `public_html/jeopardy/config.local.php` (never committed or overwritten):
   ```php
   <?php
   define('ANTHROPIC_API_KEY', 'sk-ant-...');
   // define('SIGNUP_INVITE', 'some-word');   // optional: require an invite to create host profiles
   ```
4. Check that `/jeopardy/data/secret.key` returns 403/404.
