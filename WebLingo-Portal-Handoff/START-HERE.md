# WebLingo Translator: start here

## Quick start with XAMPP (Windows, 2 minutes)

This package is already set up for XAMPP. There is no Setup page and no
database form: the website opens directly, and the tool opens after signing in.

1. Extract the zip into `C:\xampp\htdocs\weblingo` (so that
   `C:\xampp\htdocs\weblingo\index.php` exists).
2. In the XAMPP Control Panel, start **Apache** and **MySQL**.
3. Open <http://localhost/weblingo/>. This is the WebLingo website, with the
   instructions under **Guide**.
4. Click **Sign in**. The login and password are `TOOL_USERNAME` and
   `TOOL_PASSWORD` in `config.local.php`; change them there. Changing them signs
   everybody out.

**Database with all websites:** phpMyAdmin → Import → `sql/weblingo.sql` → Go.
It creates the database `weblingo` with every saved website, page and
translation. Without importing, the tool creates an empty `weblingo`
database by itself on the first visit.

The settings are in `config.local.php`: host `127.0.0.1`, port `3306`,
user `root`, and the password written there. If that password is refused, the tool
automatically tries the empty password (XAMPP's default), so a standard XAMPP
works without changes. For another port or password, change `DB_PORT` /
`DB_PASS` there.

## Install on the company cPanel server

Installing on the company cPanel server takes about 10 minutes. The full
guide, with troubleshooting, is in [DEPLOYMENT.md](DEPLOYMENT.md).
**On cPanel, first delete the XAMPP `config.local.php`** that comes with this
package, so the Setup page below asks for the cPanel database details.

1. **Database.** In cPanel → MySQL® Databases, create a database and a user and
   give the user ALL PRIVILEGES. In phpMyAdmin, select that database and import
   `sql/schema.sql`. Setup can also create the tables automatically. The
   deployment ZIP includes a clean schema. Transfer existing translations
   separately if this installation needs them.
2. **Upload:** extract this zip into the document root of a (sub)domain, e.g.
   `translate.yourcompany.com`. Turn on File Manager → Settings → *Show Hidden
   Files* and check that `.htaccess` and `uploads/.htaccess` are there. Make
   `uploads/` writable (755).
3. **PHP:** cPanel → Select PHP Version → 8.1 or newer with `pdo_mysql`,
   `curl`, `dom`, `mbstring`. Set `upload_max_filesize`/`post_max_size` to 6M.
   Run AutoSSL so the tool uses https.
4. **Open the tool address.** The first visit shows the **Setup page**: enter
   the database details, choose the tool login and password, check the LibreTranslate
   address and click *Test and save*. Setup tests everything, creates the
   tables and saves the settings itself (`config.local.php`); no file needs
   editing. Afterwards the Setup page switches itself off.
5. **Check:** sign in at `/login`. The top bar must say *Engine online*.
   Optionally, from any PC with Node.js 18+:
   `node cli/smoke-test.mjs --server https://translate.yourcompany.com`
   (set `WEBLINGO_PASSWORD` first).

In **Translate**, elapsed time appears immediately. WebLingo estimates the
remaining time after the first batch, using the observed translation speed.
Keep the tool tab open while the run completes.

In **Button position**, select **Floating on screen** to type horizontal and
vertical offsets between 0 and 2,000 pixels. For **Use the site's own
switcher**, copy the suggested selector for the menu that contains its
language options. Use `#langMenu` for `id="langMenu"`, or `.lang-menu` for
`class="lang-menu"`. An ID is preferable when it identifies one menu.

The tool opens on **Home**: every saved website is a card with its
translated percentage. A green tick means 100% translated. After a run, the
**Translate** step shows a “This website is translated” card. **Review
translations** is optional. **Mark as done** saves the website and returns
to Home. Before a run, Translate shows an estimated time. During the run, the
browser tab title shows the percentage, so you can work in other tabs.

In **Button position**, the tool lists the IDs and classes the website
already has, such as its language menu or navigation. Click **Use this
selector** to use one. The status beside the field shows whether the
selector is found on the page.

## Whole website, or only one link?

When the address is a page or folder inside a website, such as
`https://seavela.com/portal/dashboard.php`, the tool asks what to translate
(step 1, and again in **Translate**):

- **Only this link and its related pages:** starts at the link and stays in its
  folder, here `/portal/`. It never goes back to the home page or the public
  pages.
- **The whole website:** scans every page it finds, up to the page limit.

You can change the answer at any time. Pages of an earlier scan that are
outside the link are kept but no longer counted or translated.

## Scan pages behind a login with a test account

Use this for portals and member areas whose pages need a sign-in.

1. Ask the website owner for a **test (dummy) account**, for example
   `test@company.com` with its own password. Don't use a real customer's
   account.
2. Save the portal address, such as `https://seavela.com/portal/`, and choose
   the languages.
3. In **Translate**, open **Pages behind a login?**. Enter the test email and
   password. If the portal doesn't redirect to its sign-in page, also enter
   the sign-in page address. Click **Sign in and check**.
4. When it shows **✓ Signed in**, click **Start translation**. The signed-in
   pages are scanned, translated and installed like public pages. Use the
   header script or the standalone file.

When signed in, the scan follows the portal's menu to **every page of the
portal**. Pages outside the folder of the link are included when they need the
sign-in too: from `/dashboard` it also opens `/channels` and `/setup/...`.
Public pages of the same website are left out, unless you chose **The whole
website**. Menus that the app
builds in the browser are followed too (links in the page data and in the
page's own JavaScript files, as in Next.js/React admin panels). The sign-in
page itself is skipped without ending the session. Sign-in forms
that send JSON from JavaScript (React, Next.js, Vue), or that a script on the
page sends to its own address, are supported. **✓ Signed in** appears only when
the portal page itself opens; if the website sends the account back to its home
page, the tool says so. Raise
**Pages** in step 1 if the portal has more pages than the limit.

If the sign-in fails, the message says where it stopped:

- **The portal refused the sign-in: "..."**: the website itself rejected the
  email or password. Check that the same details work on the website in a
  private (incognito) window.
- **The website accepted the email and password, but the portal did not open**:
  the details are right, but this account can't open the portal page.

The standalone file of a portal has its own name, for example
`weblingo-seavela.com-portal.js`. Add it to the **portal's** template. Don't
replace the file of the public website with it.

The password is used once to sign in and is never saved. The portal session
is kept only in your tool session. Click **Forget session** to remove it. The
scanner reads pages only. It skips log-out, delete, cancel and similar links.

If the sign-in needs a code, a captcha, or Google/Microsoft, sign in with the
test account in Chrome. Press F12 and open **Network**, then reload. Open the
first request and copy the `cookie` request header. Paste it under **Paste a
session cookie** and click **Use this session**.

## Test a login-required portal on the device (alternative)

Save the full section URL, such as `https://seavela.com/portal/`, and select
the languages. Enable **Login-required portal** in **Translate**, then open
**Test & install** and copy the full console script. Sign in to the portal
in desktop Chrome with its Translator API available. Paste the script on
the dashboard and repeat on each subpage you want to verify. The first
language selection may require a model download.

For normal navigation, install the standalone script in the shared portal
template, with one WebLingo script per page. Download a fresh file after
changing settings. The portal mode translates visible text on the device.
It does not scan private pages or send their text to WebLingo or LibreTranslate.

If the server doesn't allow PHP to write files, Setup shows the settings
to paste into a new `config.local.php` next to `index.php`.

The server must be able to reach the LibreTranslate server (currently
`http://117.102.7.15:8089`). If the tool shows *Translation engine offline*,
ask the host to allow outgoing connections to that port.

How staff use the tool is described step by step, with screenshots, in
*WebLingo Translator — User Guide.pdf*; the technical overview is in
*WebLingo Translator — Workflow Guide.docx*. Both are included.
