#!/usr/bin/env node
/**
 * Smoke test for a running WebLingo Translator (local or on cPanel).
 * Read-only: it creates nothing.
 *
 *   node cli/smoke-test.mjs [--server https://translate.yourcompany.com]
 */
import process from "node:process";
import vm from "node:vm";

const i = process.argv.indexOf("--server");
const server = (i > -1 ? process.argv[i + 1] : process.env.WEBLINGO_SERVER || "http://127.0.0.1:8080").replace(/\/+$/, "");
const headers = { "X-WebLingo-Client": "smoke-test" };
if (process.env.WEBLINGO_PASSWORD) headers["X-WebLingo-Password"] = process.env.WEBLINGO_PASSWORD;

let failed = 0;
async function check(name, fn) {
  try {
    const note = await fn();
    console.log(`  ok   ${name}${note ? "  (" + note + ")" : ""}`);
  } catch (e) {
    failed++;
    console.log(`  FAIL ${name}: ${e.message}`);
  }
}
function assert(cond, msg) { if (!cond) throw new Error(msg); }
async function get(path, opts = {}) {
  const res = await fetch(server + path, { headers: { ...headers, ...(opts.headers || {}) } });
  return { res, text: await res.text() };
}

console.log(`Testing ${server}`);

await check("health: database and engine", async () => {
  const { text } = await get("/api/health");
  const h = JSON.parse(text);
  assert(h.database, "database offline: " + (h.databaseError || ""));
  assert(h.translationEngine.online, "translation engine offline: " + (h.translationEngine.error || ""));
  return `engine ${h.translationEngine.latencyMs} ms`;
});

await check("widget.js is served as JavaScript", async () => {
  const { res, text } = await get("/widget.js");
  assert(res.ok, "HTTP " + res.status);
  assert(/javascript/.test(res.headers.get("content-type") || ""), "content-type is " + res.headers.get("content-type"));
  new vm.Script(text);
  return Math.round(text.length / 1024) + " KB";
});

await check("private files are blocked", async () => {
  for (const p of ["/config.php", "/config.local.php", "/inc/App.php", "/sql/schema.sql", "/cli/weblingo.mjs"]) {
    const { res } = await get(p);
    assert(res.status === 403 || res.status === 404, `${p} returned HTTP ${res.status}`);
  }
});

let sites = [];
await check("tool API lists websites", async () => {
  const { res, text } = await get("/api/sites");
  assert(res.ok, "HTTP " + res.status + " " + text.slice(0, 120));
  sites = JSON.parse(text).sites;
  return sites.length + " website(s)";
});

await check("languages list", async () => {
  const { text } = await get("/api/languages");
  const d = JSON.parse(text);
  assert(d.languages.length > 10, "too few languages");
  return d.languages.filter((l) => l.available).length + " available";
});

const site = sites.find((s) => s.strings > 0) || sites[0];
if (site) {
  await check(`public widget config for "${site.name}"`, async () => {
    const { res, text } = await get(`/api/widget/p/${site.key}/config`, { headers: { Origin: new URL(site.url).origin } });
    assert(res.ok, "HTTP " + res.status + " " + text.slice(0, 120));
    assert(res.headers.get("access-control-allow-origin") === "*", "missing CORS header");
    const cfg = JSON.parse(text);
    assert(cfg.widget && cfg.widget.position, "no widget settings");
    return `${cfg.languages.length - 1} language(s) live, button ${cfg.widget.mode === "inline" ? "inside " + cfg.widget.selector : cfg.widget.position}`;
  });
  await check("console test script is valid JavaScript", async () => {
    const { res, text } = await get(`/api/sites/${site.id}/console`);
    assert(res.ok, "HTTP " + res.status);
    new vm.Script(text);
    assert(text.includes("WEBLINGO_PRESET"), "no embedded data");
    return Math.round(text.length / 1024) + " KB";
  });
  await check("standalone file downloads", async () => {
    const { res, text } = await get(`/download/${site.id}`);
    assert(res.ok, "HTTP " + res.status);
    assert(/attachment/.test(res.headers.get("content-disposition") || ""), "not an attachment");
    new vm.Script(text);
    return Math.round(text.length / 1024) + " KB";
  });
} else {
  console.log("  skip widget checks (no websites yet)");
}

console.log(failed ? `\n${failed} check(s) failed.` : "\nAll checks passed.");
process.exitCode = failed ? 1 : 0;
