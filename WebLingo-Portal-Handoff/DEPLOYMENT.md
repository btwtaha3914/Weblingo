# Deploying WebLingo Translator on cPanel

These steps take about 10 minutes. You need a cPanel account with PHP 7.4+
(8.x recommended) and MySQL. Node.js is only needed for the optional
command-line client.

## 1. Pick an address

Use a subdomain, for example `translate.yourcompany.com`:
**cPanel → Domains → Create a new domain**. Its document root is usually
`/home/USER/translate.yourcompany.com`.

You can also use a folder such as `public_html/translate`. Everything works
from a subfolder too.

## 2. Create the database

**cPanel → MySQL® Databases**

1. Create a database, e.g. `weblingo` (cPanel names it `USER_weblingo`).
2. Create a user with a strong password (`USER_weblingo`).
3. **Add User To Database** → tick **ALL PRIVILEGES**.

The tables are created automatically on the first visit. If you prefer, you
can import `sql/schema.sql` in **phpMyAdmin** first.

## 3. Upload the files

Upload the project to the document root, either with **File Manager → Upload**
(zip it, upload, then **Extract**) or with **Git™ Version Control**.

Upload: `index.php`, `.htaccess`, `config.php`, `config.local.example.php`,
`widget.js`, `assets/`, `inc/`, `views/`, `sql/`, `uploads/` (with its own
`.htaccess`). Make `uploads/` writable (permissions 755; File Manager →
Permissions). Translated images uploaded in Review are stored there.
Optional: `cli/` and `package.json` (blocked from the web by `.htaccess`).
`demo/` is not needed on the server.

> File Manager hides dotfiles: click **Settings → Show Hidden Files** and
> check that `.htaccess` was uploaded.

## 4. Configure (Setup page)

Open the tool address in a browser. On the first visit the **Setup page**
appears. Enter:

- **MySQL:** host (`localhost` on cPanel), port, database name, user, password
- **Tool login and password:** what staff type to sign in (password: at least
  8 characters)
- **Tool address:** filled in automatically, e.g. `https://translate.yourcompany.com`
- **LibreTranslate address** (and API key if your server uses one)

Click **Test and save**. Setup checks the database, creates the tables,
checks the translation server and writes `config.local.php` itself. The page
then switches off. To change a setting later, edit `config.local.php` in File
Manager, or delete it to run Setup again. `.htaccess` blocks it from the web.

If the host doesn't let PHP write files, Setup shows the file content to
paste into a new `config.local.php` next to `index.php`. You can also skip
Setup entirely by copying `config.local.example.php` to `config.local.php`
and filling it in by hand.

## 5. PHP settings

**cPanel → Select PHP Version** (or **MultiPHP Manager**): choose PHP 8.1+ and
enable the `pdo_mysql`, `curl`, `dom`, `mbstring` and `json` extensions. In
**Options**, set `max_execution_time` to at least `30`, and set
`upload_max_filesize` and `post_max_size` to at least `6M` (for translated
images).

Reading text in images happens in the staff member's browser. It downloads
tesseract.js and its English data (about 10 MB, once) from cdn.jsdelivr.net,
so that computer needs internet access. Chrome's built-in translator also
runs in the browser; use desktop Chrome 138+ for it.

## 6. HTTPS

**cPanel → SSL/TLS Status → Run AutoSSL** for the subdomain. The widget must
be served over HTTPS so it can run on HTTPS websites.

## 7. Open the tool

Go to `https://translate.yourcompany.com`. The bottom-left corner should
show **Engine online**. Check the installation with:

```
https://translate.yourcompany.com/api/health
```

or, from any computer with Node.js:

```bash
node cli/smoke-test.mjs --server https://translate.yourcompany.com
```

## Access control (important)

The website (`/` and `/guide`) is public. The tool (`/tool`) opens only after
signing in at `/login`.

- **Shared login:** `TOOL_USERNAME` and `TOOL_PASSWORD` in `config.local.php`.
  Everyone uses the same login and sees the same websites. Without a password
  nobody can sign in. After 10 wrong passwords an address waits 15 minutes.
  The widget files stay public, which they must be for websites to load them.
- **Contact address:** set `CONTACT_EMAIL` to show it to people who need a
  login.
- **cPanel → Directory Privacy:** this also password-protects `widget.js` and
  the widget API, which **breaks the script on websites**. Don't use it unless
  you protect only a separate admin copy.
- **IP allow-list:** in `.htaccess`, deny everything except your office IP,
  but leave `widget.js` and `api/widget/` open. This also hides the website.

## Vercel and Supabase

`vercel.json` runs the same code on Vercel with the community PHP runtime. The
tool there keeps its data in Supabase (PostgreSQL); XAMPP and cPanel keep using
MySQL. To connect them, run this on the computer that has the websites:

```powershell
powershell -ExecutionPolicy Bypass -File cli/setup-supabase.ps1
```

It copies the websites to an empty Supabase project and saves `DATABASE_URL`,
`TOOL_USERNAME` and `TOOL_PASSWORD` in Vercel. Then deploy again. Uploaded
replacement images are not kept on Vercel; use cPanel if you need them.

## Node.js on cPanel (optional)

The Node client talks to the tool over HTTPS, so it can run on your own
computer. To run it on the server instead, open **cPanel → Terminal**:

```bash
cd ~/translate.yourcompany.com
node -v                                  # needs 18+; if missing, use "Setup Node.js App" to install a version
node cli/weblingo.mjs health --server https://translate.yourcompany.com
```

You don't need to create a Node.js *application* in cPanel. The CLI is a
script, not a web server.

## Updating

Upload the new files over the old ones, but **keep `config.local.php`**.
Database changes are applied automatically on the next visit.

## Troubleshooting

| Problem | Fix |
| --- | --- |
| Tool shows **Database not ready** | Check the `DB_*` values and that the user has ALL PRIVILEGES on the database. |
| **Translation engine offline** | The cPanel server must reach `LIBRETRANSLATE_URL`. Some hosts block outgoing connections to unusual ports, so ask your host to allow port 8089 or put LibreTranslate behind HTTPS on port 443. |
| Every page returns 404 | `.htaccess` is missing or `mod_rewrite` is off. Upload `.htaccess` (show hidden files). |
| Pages scan but find no text | The site builds its pages with JavaScript. Install the header script: it reports text it sees in visitors' browsers, and the next **Translate** run translates it. |
| Button does not show on the website | Open DevTools → Console on the website and look for `WebLingo` messages. Common causes: the domain isn't in *Allowed domains*, no translations are approved yet, or the inline placement element doesn't exist (it then floats). |
| Scan says "blocked for security" | The tool refuses to scan private/internal addresses. For an internal test server, add its exact `host:port` to `EXTRACTION_ALLOWED_PRIVATE_HOSTS`. |
| Long sites time out | Scanning and translating run in small steps, but very slow hosts may need `max_execution_time` raised to 60. |
