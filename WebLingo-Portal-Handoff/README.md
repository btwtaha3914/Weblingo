# WebLingo Translator

A tool for translating websites. Enter a website address, pick the
languages, and WebLingo scans the site and translates it with your own
LibreTranslate server. You then choose where the language button sits and get
a script for that website. Test the script in the browser console first, then
install it in the site header or in WordPress.

- **Stack:** PHP 7.4+ (8.x recommended), MySQL 5.7+/MariaDB 10.3+, and Node.js 18+ for the command-line client. Runs on ordinary cPanel hosting.
- **One script per website:** every website gets its own key and its own scripts. All websites, pages, texts, translations, button settings and generated scripts are stored in MySQL.
- **Flexible button placement:** float it at any of 8 screen positions with pixel offsets (and a different position on phones), or put it inside any element of the site's template (menu, header, footer, or a `<div id="weblingo-switcher">` you place yourself). You can also drag it in the live preview. Placement is stored on the server, so you can change it later without editing the website.
- **Sites that already have a language switcher:** the scan recognises GTranslate, Google Translate, WPML, Polylang, TranslatePress, Weglot, ConveyThis and generic language menus. Choose *Use the site's own switcher*: no extra button is added, and the site's own menu drives WebLingo.
- **Pages behind a login:** sign in once with a test (dummy) account in step 3. The server keeps the portal session (never the password) and scans the signed-in pages like public ones. A pasted Cookie header also works for sign-ins with codes or Google/Microsoft. See START-HERE.md.
- **Whole site:** the scan follows links on every page it reads (not just the home page) and reads `sitemap.xml`, up to the page limit.
- **Pages that were not scanned, and news added later:** when the button finds text with no translation, it asks the tool to translate it on the spot (memory, then LibreTranslate) and saves the result, so the next visitor gets it instantly. A daily limit per website (`LIVE_TRANSLATE_DAILY_CHARS`) prevents abuse.
- **Text inside images:** banner text is read in the staff browser (OCR with tesseract.js), translated with the rest, and drawn over the image in the original colours. For important banners, upload a designed translated image per language instead.
- **Flags:** real flag images (the bundled SVGs in `assets/flags/`), so they show on Windows too.

## Translation engines and memory

1. **Translation memory (MySQL)**: every text is first looked up in `shared_translation_memory`, which holds all translations ever made, across all websites. Hits are reused instantly.
2. **Chrome's built-in translator**: when the tool runs in desktop Chrome 138+, the remaining texts are translated on that computer (free, usually good quality). This is part of Chrome itself, not an extension. If Chrome doesn't answer within 4 s, or can't handle a language, it's skipped.
3. **LibreTranslate**: whatever is still left goes to your LibreTranslate server.

Every result is saved to the memory, and the header script serves all of them as one dictionary. In step 3 you can choose *LibreTranslate only*.

## How it works

```
 Tool (PHP)                                   Your LibreTranslate server
 1 Website    URL, name, pages to scan
 2 Languages  pick any number
 3 Translate  scan pages ─► texts in MySQL ─► translate in batches ─┘
 4 Button     position / inside element / style / colour (live preview, drag)
 5 Install    A) console test script  B) header <script> / WordPress / standalone .js
              C) check the live site
 6 Review     edit any translation

 Visitor's browser on the website
 <script src="https://TOOL/widget.js" data-project-key="wl_…">
    ─► /api/widget/p/{key}/config     languages + button settings
    ─► /api/widget/p/{key}/t/{lang}   translations (cached per version)
    ─► swaps the text in place (links kept, right-to-left for ar/ur/he/fa)
```

### Console test across pages

A script pasted into the browser console is lost when the browser loads a
new page. In test mode, links to other pages of the same site are opened
inside the tab instead: the new page's content replaces the old one, and the
chosen language and the button stay. Back/forward work too. The site's own
scripts are not re-run in test mode, so sliders may not animate there. That
only affects the test, not the installed header script.

### The three scripts

| Script | Where | Needs the tool server? | Updates automatically? |
| --- | --- | --- | --- |
| **Console test** | Paste into DevTools → Console on the live site | No (data is embedded) | n/a: only your tab, a reload removes it |
| **Header script** | `<head>` of the site, or WordPress via WPCode | Yes | Yes: translations and button settings |
| **Standalone file** | Upload the `.js` to the site | No | No: download it again after changes |

## Project layout

```
index.php, .htaccess        front controller + Apache rules (cPanel)
config.php                  settings (reads config.local.php)
config.local.php            ready-made local settings (127.0.0.1:3306, root; XAMPP empty password as fallback)
config.local.example.php    template for other servers (cPanel)
widget.js                   the language switcher that runs on websites
assets/flags/               flag images (flag-icons, MIT)
uploads/                    translated images uploaded per language (must be writable)
assets/tool.css, tool.js    the tool screen
views/                      website (home, guide, sign in), tool, preview page
inc/                        PHP classes (API, extractor, translation engine, scripts)
sql/schema.sql              MySQL schema (also created automatically on first visit)
sql/weblingo.sql            full database export with all websites (phpMyAdmin > Import)
cli/weblingo.mjs            Node.js command-line client
cli/smoke-test.mjs          Node.js check for a running installation
demo/                       sample website to test with
```

## Run locally

Requirements: PHP 8 with `pdo_mysql`, `curl`, `dom`, `mbstring`; MySQL; Node 18+.

```bash
cp config.local.example.php config.local.php   # set DB_* and LIBRETRANSLATE_URL
php -S 127.0.0.1:8080 router.php               # website: http://127.0.0.1:8080, tool: /tool
```

Tables are created on the first visit. To translate the bundled demo site,
serve it on a second port (PHP's dev server handles one request at a time):

```bash
php -S 127.0.0.1:8081 -t demo
```

Then add this to `config.local.php`:
`'EXTRACTION_ALLOWED_PRIVATE_HOSTS' => '127.0.0.1:8081'`.

## Free public demo from this PC

```powershell
powershell -ExecutionPolicy Bypass -File demo-server\start-demo.ps1
```

This starts a separate Apache from XAMPP on port 8090 (with the same
`.htaccess` rules as cPanel) and a free Cloudflare quick tunnel. It prints and
opens a public `https://….trycloudflare.com` address. Keep the window open
during the demo and press Enter to stop. The address changes each time, so
copy the scripts from step 5 again after a restart. `demo-server/` is not
part of the deployment zip.

## Command line (Node.js)

```bash
node cli/weblingo.mjs health  --server https://translate.yourcompany.com
node cli/weblingo.mjs translate https://example.com --langs es,ar,ur --pages 20 --out ./dist
node cli/weblingo.mjs position 3 --position top-right --offset 24,90 --mobile bottom-center
node cli/weblingo.mjs position 3 --mode inline --target ".main-navigation" --insert append
node cli/weblingo.mjs scripts 3 --out ./dist
node cli/weblingo.mjs check 3
npm test -- --server https://translate.yourcompany.com     # read-only smoke test
```

Set `WEBLINGO_SERVER` to skip `--server`. Set `WEBLINGO_PASSWORD` to
the tool password too.

## Deploy to cPanel

See [DEPLOYMENT.md](DEPLOYMENT.md).

## Translation server

The tool uses LibreTranslate (`LIBRETRANSLATE_URL`). For setting up your own
server, see [LIBRETRANSLATE_DEPLOY.md](LIBRETRANSLATE_DEPLOY.md).
