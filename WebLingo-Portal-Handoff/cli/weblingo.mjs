#!/usr/bin/env node
/**
 * WebLingo Translator: command-line client (Node.js 18+, no dependencies).
 *
 * Talks to the PHP tool's API, so it does exactly what the web screen does:
 * scan a website, translate it, set the button position, generate scripts.
 *
 *   node cli/weblingo.mjs help
 *
 * Server address:  --server https://translate.yourcompany.com   or  WEBLINGO_SERVER
 * Tool password:   WEBLINGO_PASSWORD (only if TOOL_PASSWORD is set on the server)
 */
import { mkdir, writeFile } from "node:fs/promises";
import { join, resolve } from "node:path";
import process from "node:process";

const HELP = `WebLingo Translator CLI

Usage: node cli/weblingo.mjs <command> [options]

Commands
  health                         Check the server, database and translation engine
  sites                          List saved websites
  translate <url> --langs es,ar  Scan + translate a website (creates or updates it)
      --name "Company"             Website name
      --pages 15                   Pages to scan (default 15)
      --out ./dist                 Also save the standalone + console scripts there
      (any "position" option below can be added too)
  position <id> [options]        Change where the language button appears
      --position bottom-right      top-left|top-center|top-right|middle-left|
                                   middle-right|bottom-left|bottom-center|bottom-right
      --offset 20,20               Distance from the side,top/bottom in pixels
      --mobile bottom-center       Different position on phones ("" = same)
      --mode inline --target "header nav" --insert append
                                   Put the button inside a page element instead
      --style pill|compact|icon  --accent "#2563eb"  --theme auto|light|dark
      --default es                 Language shown first
  scripts <id> [--out ./dist]    Print the header tag; save standalone + console files
  check <id> [--url URL]         Check if the script is installed on the live site

Options
  --server URL     Tool address (default: $WEBLINGO_SERVER or http://127.0.0.1:8080)
`;

// ---------------------------------------------------------------------------
// Arguments
// ---------------------------------------------------------------------------
function parseArgs(argv) {
  const out = { _: [] };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a.startsWith("--")) {
      const [k, inline] = a.slice(2).split("=", 2);
      if (inline !== undefined) out[k] = inline;
      else if (i + 1 < argv.length && !argv[i + 1].startsWith("--")) out[k] = argv[++i];
      else out[k] = true;
    } else out._.push(a);
  }
  return out;
}

const args = parseArgs(process.argv.slice(2));
const server = String(args.server || process.env.WEBLINGO_SERVER || "http://127.0.0.1:8080").replace(/\/+$/, "");
const password = process.env.WEBLINGO_PASSWORD || "";
const tty = process.stdout.isTTY;
const c = (code, s) => (tty ? `\x1b[${code}m${s}\x1b[0m` : s);
const green = (s) => c(32, s), red = (s) => c(31, s), dim = (s) => c(2, s), bold = (s) => c(1, s), yellow = (s) => c(33, s);

// ---------------------------------------------------------------------------
// API
// ---------------------------------------------------------------------------
async function request(method, path, body, { raw = false } = {}) {
  const headers = { Accept: "application/json", "X-WebLingo-Client": "cli" };
  if (password) headers["X-WebLingo-Password"] = password;
  if (body !== undefined) headers["Content-Type"] = "application/json";
  let res;
  try {
    res = await fetch(server + path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
  } catch (e) {
    throw new Error(`Cannot reach ${server} (${e.cause?.code || e.message}). Is the server address right?`);
  }
  if (raw) {
    if (!res.ok) throw new Error(`${path}: HTTP ${res.status}`);
    return res.text();
  }
  const text = await res.text();
  let data;
  try { data = text ? JSON.parse(text) : {}; } catch { throw new Error(`${path}: unexpected response (HTTP ${res.status})`); }
  if (!res.ok || (data.ok === false && data.error)) {
    const err = new Error(data.error || `HTTP ${res.status}`);
    err.status = res.status;
    err.engine = !!data.engine;
    throw err;
  }
  return data;
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

function bar(done, total, width = 28) {
  const pct = total ? Math.min(1, done / total) : 1;
  const n = Math.round(pct * width);
  return "█".repeat(n) + "░".repeat(width - n) + ` ${String(Math.floor(pct * 100)).padStart(3)}%`;
}

function settingsFromArgs(a) {
  const s = {};
  if (a.position) s.position = String(a.position);
  if (a.offset) {
    const [x, y] = String(a.offset).split(/[,x ]/).map((n) => parseInt(n, 10));
    if (!Number.isNaN(x)) s.offsetX = x;
    if (!Number.isNaN(y)) s.offsetY = y;
  }
  if (a.mobile !== undefined) s.mobilePosition = a.mobile === true ? "" : String(a.mobile);
  if (a.mode) s.mode = String(a.mode);
  if (a.target) { s.selector = String(a.target); s.mode = s.mode || "inline"; }
  if (a.insert) s.insert = String(a.insert);
  if (a.style) s.style = String(a.style);
  if (a.accent) s.accent = String(a.accent);
  if (a.theme) s.theme = String(a.theme);
  if (a.default !== undefined) s.defaultLanguage = a.default === true ? "" : String(a.default);
  return s;
}

function hostOf(url) {
  try { return new URL(url).hostname.replace(/[^a-z0-9.-]+/gi, "-"); } catch { return "site"; }
}

// ---------------------------------------------------------------------------
// Commands
// ---------------------------------------------------------------------------
async function cmdHealth() {
  const res = await fetch(server + "/api/health").catch((e) => { throw new Error(`Cannot reach ${server}: ${e.message}`); });
  const h = await res.json();
  const e = h.translationEngine || {};
  console.log(`Server     ${green(server)}`);
  console.log(`Database   ${h.database ? green("ok") : red("offline " + (h.databaseError || ""))}`);
  console.log(`Engine     ${e.online ? green(`online (${e.latencyMs} ms)`) : red("offline " + (e.error || ""))}`);
  console.log(`Password   ${h.toolLocked ? (password ? "set (WEBLINGO_PASSWORD)" : yellow("required: set WEBLINGO_PASSWORD")) : "not required"}`);
  if (!h.ok) process.exitCode = 1;
}

async function cmdSites() {
  const { sites } = await request("GET", "/api/sites");
  if (!sites.length) return console.log("No websites yet. Try: node cli/weblingo.mjs translate https://example.com --langs es,ar");
  for (const s of sites) {
    const langs = s.languages.map((l) => `${l.code} ${l.percent}%`).join(", ");
    console.log(`${bold("#" + s.id)}  ${s.name}  ${dim(s.url)}\n     ${s.pages} pages · ${s.strings} texts · ${langs} · button ${s.settings.mode === "inline" ? "inside " + s.settings.selector : s.settings.position}`);
  }
}

async function cmdTranslate() {
  const url = args._[1];
  const langs = String(args.langs || args.languages || "").split(/[\s,]+/).filter(Boolean);
  if (!url || !langs.length) throw new Error("Usage: translate <url> --langs es,ar,ur");
  const settings = settingsFromArgs(args);
  const { site, created } = await request("POST", "/api/sites", {
    url, name: args.name ? String(args.name) : undefined, languages: langs,
    settings: Object.keys(settings).length ? settings : undefined,
  });
  console.log(`${created ? "Created" : "Updated"} website ${bold("#" + site.id)} ${site.name} (${site.url})`);

  const pages = Math.max(1, parseInt(args.pages, 10) || 15);
  console.log(dim(`Scanning up to ${pages} pages…`));
  const disc = await request("POST", `/api/sites/${site.id}/discover`, { maxPages: pages });
  console.log(`  ${green("✓")} ${disc.home.url}  ${dim(disc.home.strings + " texts")}`);
  for (const pageUrl of disc.pages) {
    const r = await request("POST", `/api/sites/${site.id}/scan`, { url: pageUrl }).catch((e) => ({ ok: false, error: e.message }));
    if (r.ok === false) console.log(`  ${red("✕")} ${pageUrl}  ${dim(r.error)}`);
    else console.log(`  ${green("✓")} ${r.url}  ${dim(r.strings + " texts")}`);
  }

  const { jobs } = await request("POST", `/api/sites/${site.id}/jobs`, { languages: langs });
  for (const job of jobs) {
    if (!job.total) { console.log(`${job.language}  nothing new to translate`); continue; }
    let retries = 0;
    for (;;) {
      let p;
      try {
        p = (await request("POST", `/api/jobs/${job.id}/step`)).job;
        retries = 0;
      } catch (e) {
        if ((e.engine || e.status >= 500) && retries < 4) { retries++; await sleep(2000 * retries); continue; }
        throw e;
      }
      if (tty) process.stdout.write(`\r${job.language.padEnd(6)} ${bar(p.done, p.total)}  ${p.done}/${p.total}${p.failed ? red(" " + p.failed + " failed") : ""}   `);
      if (["completed", "completed_with_errors", "failed"].includes(p.status)) {
        if (!tty) console.log(`${job.language}: ${p.done}/${p.total}${p.failed ? ", " + p.failed + " failed" : ""}`);
        else process.stdout.write("\n");
        if (p.status === "failed") console.log(red(`  ${p.lastError || "failed"}`));
        break;
      }
    }
  }
  console.log(green("Translation finished."));
  await cmdScripts(site.id);
}

async function cmdPosition() {
  const id = parseInt(args._[1], 10);
  if (!id) throw new Error("Usage: position <siteId> --position top-left --offset 24,24");
  const settings = settingsFromArgs(args);
  if (!Object.keys(settings).length) throw new Error("Give at least one option, e.g. --position top-right");
  const { settings: saved } = await request("PUT", `/api/sites/${id}/settings`, settings);
  console.log(green("Saved."), saved.mode === "inline"
    ? `Button inside "${saved.selector}" (${saved.insert}).`
    : `Button at ${saved.position}, ${saved.offsetX}px / ${saved.offsetY}px${saved.mobilePosition ? ", phones: " + saved.mobilePosition : ""}.`);
  console.log(dim("Websites using the header script pick this up within a minute. Re-download standalone files."));
}

async function cmdScripts(idArg) {
  const id = idArg || parseInt(args._[1], 10);
  if (!id) throw new Error("Usage: scripts <siteId> [--out ./dist]");
  const { site } = await request("GET", `/api/sites/${id}`);
  const s = await request("GET", `/api/sites/${id}/scripts`);
  console.log("\n" + bold("Header script") + dim(" (paste before </head>, or in WordPress via WPCode → Header):"));
  console.log(s.loader);
  if (args.out) {
    const dir = resolve(String(args.out));
    await mkdir(dir, { recursive: true });
    const host = hostOf(site.url);
    const standalone = await request("GET", `/download/${id}`, undefined, { raw: true });
    const consoleJs = await request("GET", `/api/sites/${id}/console`, undefined, { raw: true });
    const a = join(dir, `weblingo-${host}.js`);
    const b = join(dir, `weblingo-${host}.console.js`);
    await writeFile(a, standalone);
    await writeFile(b, consoleJs);
    console.log(`\n${green("Saved")} ${a}  ${dim("(standalone, " + Math.round(standalone.length / 1024) + " KB)")}`);
    console.log(`${green("Saved")} ${b}  ${dim("(paste into the browser console on " + site.url + " to test)")}`);
  } else {
    console.log(dim("\nAdd --out ./dist to save the standalone file and the console test script."));
  }
}

async function cmdCheck() {
  const id = parseInt(args._[1], 10);
  if (!id) throw new Error("Usage: check <siteId> [--url https://example.com/page]");
  const r = await request("POST", `/api/sites/${id}/check`, { url: args.url ? String(args.url) : "" });
  console.log(`${r.url}`);
  console.log(r.installed ? green("✓ The WebLingo script for this website is installed.") : red("✕ The script for this website was not found on the page."));
  if (!r.installed && r.widgetScriptFound) console.log(yellow("! widget.js is on the page but with another website key."));
  if (r.inlineTargetFound === false) console.log(yellow("! The placement element was not found in the page HTML."));
  if (!r.installed) process.exitCode = 2;
}

const commands = { health: cmdHealth, sites: cmdSites, translate: cmdTranslate, position: cmdPosition, scripts: () => cmdScripts(), check: cmdCheck };
const name = args._[0];
if (!name || name === "help" || args.help) {
  console.log(HELP);
} else if (!commands[name]) {
  console.error(red(`Unknown command "${name}".`) + "\n" + HELP);
  process.exitCode = 1;
} else {
  commands[name]().catch((e) => {
    console.error(red("Error: ") + e.message);
    process.exitCode = 1;
  });
}
