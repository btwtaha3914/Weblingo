/*!
 * WebLingo website translation widget
 *
 * Install (generated per website by the WebLingo Translator tool):
 *   <script src="https://YOUR-TOOL-DOMAIN/widget.js" data-project-key="wl_..." defer></script>
 *
 * Button placement, style and colour are set in the tool and loaded from the
 * server, so they can be changed later without editing the website. Any of
 * these optional attributes overrides the tool setting on one site:
 *   data-mode="floating|inline|external"
 *   data-switcher="[data-weblingo-trigger]" (external mode, existing flag button)
 *   data-position="top-left|top-center|top-right|middle-left|middle-right|bottom-left|bottom-center|bottom-right"
 *   data-mobile-position="(same values, used below 600px width)"
 *   data-offset-x="20" data-offset-y="20"      (pixels from the edge)
 *   data-target="#my-menu" data-insert="append|prepend|before|after"   (inline mode)
 *   data-style="pill|compact|icon" data-accent="#2563eb" data-theme="auto|light|dark"
 *   data-default-language="es" data-languages="es,fr,ar"
 *
 * Or put <div id="weblingo-switcher"></div> anywhere in the template and set
 * the placement to "Inside an element" in the tool.
 *
 * The project key is a public identifier (like a publishable key); it grants
 * read-only access to approved translations for the project's allowed domains.
 *
 * Segmentation rules MUST stay identical to inc/Extractor.php + inc/Segments.php.
 */
(function () {
  "use strict";
  if (window.__weblingoLoaded) return;
  window.__weblingoLoaded = true;

  // ---------------------------------------------------------------------------
  // Configuration
  //
  // Two ways to start:
  //  1. <script src=".../widget.js" data-project-key="wl_..."> (live loader:
  //     settings and translations come from the WebLingo server).
  //  2. window.WEBLINGO_PRESET = { key, api, config, dictionaries, ... } set
  //     right before this code (standalone file / console test / tool preview):
  //     everything is embedded, nothing is downloaded.
  // ---------------------------------------------------------------------------
  var preset = window.WEBLINGO_PRESET || null;
  try { delete window.WEBLINGO_PRESET; } catch (e) { window.WEBLINGO_PRESET = undefined; }

  var script = null;
  if (!preset) {
    script = document.currentScript;
    if (!script) {
      var all = document.querySelectorAll("script[data-project-key],script[data-project-id]");
      script = all[all.length - 1] || null;
    }
    if (!script) { window.__weblingoLoaded = false; return; }
  }

  function attr(name, fallback) {
    if (preset) {
      var key = name.replace(/^data-/, "").replace(/-([a-z])/g, function (_, c) { return c.toUpperCase(); });
      var pv = preset.options ? preset.options[key] : undefined;
      return pv === undefined || pv === null || pv === "" ? fallback : String(pv);
    }
    var v = script.getAttribute(name);
    return v === null || v === "" ? fallback : v;
  }

  var projectKey = preset ? String(preset.key || "preview") : attr("data-project-key", attr("data-project-id", ""));
  if (!projectKey) {
    if (window.console) console.error("[WebLingo] Missing data-project-key on the widget script tag. The widget is not running.");
    window.__weblingoLoaded = false;
    return;
  }
  var apiBase = preset ? String(preset.api || "") : attr("data-api-url", "");
  if (!apiBase && script) {
    try { apiBase = new URL(script.src).origin + new URL(script.src).pathname.replace(/\/widget\.js$/, ""); } catch (e) { apiBase = ""; }
  }
  apiBase = apiBase.replace(/\/+$/, "");
  var langFilter = attr("data-languages", "");
  // Placement/look come from the server (set in the tool). A data-* attribute
  // on the script tag overrides the server value for that one setting.
  var overrides = {
    mode: attr("data-mode", ""), position: attr("data-position", ""), mobilePosition: attr("data-mobile-position", ""),
    offsetX: attr("data-offset-x", ""), offsetY: attr("data-offset-y", ""), selector: attr("data-target", ""),
    insert: attr("data-insert", ""), style: attr("data-style", ""), accent: attr("data-accent", ""), theme: attr("data-theme", ""),
    defaultLanguage: attr("data-default-language", ""), externalSelector: attr("data-switcher", "")
  };
  var settings = null; // resolved once the project config is known
  var position = "bottom-right";
  var accent = "#2563eb";
  var theme = "auto";
  var defaultLanguage = "";
  var observeChanges = attr("data-observe", "true") !== "false";
  var reportMissing = attr("data-report-missing", preset ? "false" : "true") !== "false";
  var debug = attr("data-debug", "true") !== "false";
  // Fill text that has no approved translation with Chrome's built-in,
  // on-device translator (desktop Chrome 138+, HTTPS only). data-instant="false" disables.
  var instant = attr("data-instant", "true") !== "false";
  var testMode = !!(preset && preset.test);
  var designMode = !!(preset && preset.design);

  var DEFAULT_SETTINGS = {
    mode: "floating", position: "bottom-right", mobilePosition: "", offsetX: 20, offsetY: 20,
    selector: "#weblingo-switcher", insert: "append", style: "pill", accent: "#2563eb", theme: "auto", defaultLanguage: "",
    externalSelector: "", englishFlag: "gb"
  };
  var POSITIONS = ["top-left", "top-center", "top-right", "middle-left", "middle-right", "bottom-left", "bottom-center", "bottom-right"];
  function resolveSettings(server) {
    var s = {}, k;
    for (k in DEFAULT_SETTINGS) s[k] = DEFAULT_SETTINGS[k];
    if (server) for (k in server) if (server[k] !== undefined && server[k] !== null && k in DEFAULT_SETTINGS) s[k] = server[k];
    for (k in overrides) if (overrides[k] !== "") s[k] = overrides[k];
    if (POSITIONS.indexOf(s.position) === -1) s.position = "bottom-right";
    if (s.mobilePosition && POSITIONS.indexOf(s.mobilePosition) === -1) s.mobilePosition = "";
    s.offsetX = Math.max(0, Math.min(2000, parseInt(s.offsetX, 10) || 0));
    s.offsetY = Math.max(0, Math.min(2000, parseInt(s.offsetY, 10) || 0));
    if (["floating", "inline", "external"].indexOf(s.mode) === -1) s.mode = "floating";
    if (s.mode === "external" && !s.externalSelector) s.mode = "floating";
    if (["append", "prepend", "before", "after"].indexOf(s.insert) === -1) s.insert = "append";
    if (["pill", "compact", "icon"].indexOf(s.style) === -1) s.style = "pill";
    if (["auto", "light", "dark"].indexOf(s.theme) === -1) s.theme = "auto";
    return s;
  }

  // ---------------------------------------------------------------------------
  // Console logging: every widget action is logged with a [WebLingo] prefix so
  // site owners can follow what happens. Turn off with data-debug="false".
  // Errors are always logged.
  // ---------------------------------------------------------------------------
  var LOG_STYLE = "color:#fff;background:#2563eb;border-radius:3px;padding:1px 5px;font-weight:600";
  function log(message, details) {
    if (!debug || !window.console) return;
    if (details === undefined) console.info("%cWebLingo%c " + message, LOG_STYLE, "");
    else console.info("%cWebLingo%c " + message, LOG_STYLE, "", details);
  }
  function logError(message, err) {
    if (window.console) console.error("[WebLingo] " + message, err === undefined ? "" : err);
  }
  function since(t0) { return Math.round(performance.now() - t0) + " ms"; }
  var STORAGE_KEY = "weblingo:lang:" + projectKey;

  // ---------------------------------------------------------------------------
  // Segmentation (mirror of src/lib/segments.ts + extractor.ts)
  // ---------------------------------------------------------------------------
  function toSet(list) { var o = {}; for (var i = 0; i < list.length; i++) o[list[i]] = true; return o; }
  var SKIP_TAGS = toSet(["script", "style", "noscript", "template", "svg", "math", "code", "pre", "iframe", "textarea", "select", "canvas", "video", "audio", "object", "head"]);
  var INLINE_TAGS = toSet(["a", "abbr", "b", "bdi", "bdo", "cite", "data", "dfn", "em", "font", "i", "mark", "q", "s", "small", "span", "strong", "sub", "sup", "time", "u", "label", "del", "ins"]);
  var ATOM_TAGS = toSet(["br", "wbr", "img", "svg", "code", "kbd", "samp", "var", "math", "script", "style", "noscript", "template", "picture", "input", "canvas"]);
  var TEXT_ATTRIBUTES = ["alt", "title", "placeholder", "aria-label"];
  var VALUE_INPUT_TYPES = toSet(["button", "submit", "reset"]);
  var ROOT_ID = "weblingo-root";

  var owned = new WeakSet();          // nodes WebLingo created or is currently holding translated
  var textRecords = new WeakMap();    // original text node -> record (in-place translation)

  function tagOf(el) { return (el.localName || el.nodeName || "").toLowerCase(); }

  function isNoTranslate(el) {
    var tr = el.getAttribute("translate");
    return el.hasAttribute("data-no-translate") || (tr && tr.toLowerCase() === "no") ||
      /(^|\s)notranslate(\s|$)/.test(el.getAttribute("class") || "");
  }

  function isExcluded(el) {
    var tag = tagOf(el);
    if (SKIP_TAGS[tag]) return true;
    if (el.id === ROOT_ID) return true;
    if (el.hasAttribute("hidden")) return true;
    if (isNoTranslate(el)) return true;
    if (tag === "input" && (el.getAttribute("type") || "").toLowerCase() === "hidden") return true;
    var style = (el.getAttribute("style") || "").toLowerCase().replace(/\s+/g, "");
    if (style.indexOf("display:none") !== -1 || style.indexOf("visibility:hidden") !== -1) return true;
    return false;
  }

  function classify(node) {
    if (node.nodeType === 3) return "text";
    if (node.nodeType !== 1) return "ignore";
    var tag = tagOf(node);
    if (INLINE_TAGS[tag] && isExcluded(node)) return "atom";
    if (ATOM_TAGS[tag]) return "atom";
    if (isExcluded(node)) return "skip";
    if (INLINE_TAGS[tag] && isInlineOnly(node)) return "inline";
    return "block";
  }

  function isInlineOnly(el) {
    var c = el.childNodes;
    for (var i = 0; i < c.length; i++) {
      var k = classify(c[i]);
      if (k === "block" || k === "skip") return false;
    }
    return true;
  }

  function escapeText(t) { return t.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;"); }
  function normalize(t) { return t.replace(/\s+/g, " ").replace(/^ | $/g, ""); }
  function unescapeText(t) {
    return t.replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&#39;/g, "'")
      .replace(/&nbsp;/g, " ")
      .replace(/&#x([0-9a-f]+);/gi, function (_, h) { return String.fromCodePoint(parseInt(h, 16)); })
      .replace(/&#(\d+);/g, function (_, d) { return String.fromCodePoint(parseInt(d, 10)); })
      .replace(/&amp;/g, "&");
  }
  var LETTER_RE;
  try { LETTER_RE = new RegExp("\\p{L}", "u"); } catch (e) { LETTER_RE = /[A-Za-zÀ-￿]/; }
  function plainOf(skel) { return normalize(unescapeText(skel.replace(/<\/?g\d+>/g, " "))); }
  function meaningful(plain) { return plain.length >= 2 && LETTER_RE.test(plain); }

  function buildSkeleton(nodes, counter, map) {
    var out = "";
    for (var i = 0; i < nodes.length; i++) {
      var n = nodes[i];
      var kind = classify(n);
      if (kind === "text") {
        out += escapeText(n.nodeValue || "");
      } else if (kind === "atom") {
        counter.n++;
        map[counter.n] = { el: n, atom: true };
        out += "<g" + counter.n + "></g" + counter.n + ">";
      } else if (kind === "inline") {
        counter.n++;
        var k = counter.n;
        map[k] = { el: n, atom: false };
        out += "<g" + k + ">" + buildSkeleton(n.childNodes, counter, map) + "</g" + k + ">";
      }
    }
    return out;
  }

  function containsOwned(nodes) {
    for (var i = 0; i < nodes.length; i++) if (owned.has(nodes[i])) return true;
    return false;
  }

  function flushRun(run, container, out) {
    if (!run.length || containsOwned(run)) return;
    var sig = [];
    for (var i = 0; i < run.length; i++) {
      var n = run[i];
      if (n.nodeType === 3 && !(n.nodeValue || "").trim()) continue;
      sig.push(n);
    }
    var hasText = false;
    for (var t = 0; t < sig.length; t++) if (sig[t].nodeType === 3) { hasText = true; break; }
    if (!hasText) {
      // No loose text, only inline elements (a nav of links...): one unit per element.
      for (var e = 0; e < sig.length; e++) if (classify(sig[e]) === "inline") processContainer(sig[e], out);
      return;
    }
    var map = {};
    var skeleton = normalize(buildSkeleton(run, { n: 0 }, map));
    if (!skeleton || skeleton.length > 5000 || !meaningful(plainOf(skeleton))) return;
    out.push({ kind: "run", container: container, nodes: run.slice(), skeleton: skeleton, map: map });
  }

  function processContainer(container, out) {
    if (owned.has(container)) return;
    var run = [];
    var children = container.childNodes;
    for (var i = 0; i < children.length; i++) {
      var child = children[i];
      var kind = classify(child);
      if (kind === "text" || kind === "inline" || kind === "atom") {
        run.push(child);
      } else if (kind !== "ignore") {
        flushRun(run, container, out);
        run = [];
        if (kind === "block") processContainer(child, out);
      }
    }
    flushRun(run, container, out);
  }

  function collectAttributes(root, out) {
    var children = root.children;
    for (var i = 0; i < children.length; i++) {
      var c = children[i];
      var tag = tagOf(c);
      var excluded = isExcluded(c);
      if (!excluded || (!SKIP_TAGS[tag] && (tag === "img" || tag === "input") && !isNoTranslate(c))) {
        for (var a = 0; a < TEXT_ATTRIBUTES.length; a++) pushAttr(c, TEXT_ATTRIBUTES[a], out);
        if (tag === "input" && VALUE_INPUT_TYPES[(c.getAttribute("type") || "").toLowerCase()]) pushAttr(c, "value", out);
      }
      if (!excluded) collectAttributes(c, out);
    }
  }

  function pushAttr(el, name, out) {
    var rec = attrRecordOf(el, name);
    var v = rec ? rec.original : el.getAttribute(name);
    if (!v) return;
    var skel = normalize(escapeText(v));
    if (skel && meaningful(plainOf(skel))) out.push({ kind: "attr", el: el, name: name, skeleton: skel });
  }

  function collectSegments(root) {
    var out = [];
    processContainer(root, out);
    collectAttributes(root, out);
    return out;
  }

  // ---------------------------------------------------------------------------
  // SHA-256 (synchronous, so it also works on plain-http pages)
  // ---------------------------------------------------------------------------
  var K256 = [
    0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
    0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
    0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
    0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
    0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
    0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
    0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
    0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
  ];
  var hashCache = new Map();
  function sha256(str) {
    var cached = hashCache.get(str);
    if (cached) return cached;
    var bytes = new TextEncoder().encode(str);
    var len = bytes.length;
    var padded = new Uint8Array(Math.ceil((len + 9) / 64) * 64);
    padded.set(bytes);
    padded[len] = 0x80;
    var view = new DataView(padded.buffer);
    view.setUint32(padded.length - 8, Math.floor((len * 8) / 0x100000000), false);
    view.setUint32(padded.length - 4, (len * 8) >>> 0, false);
    var H = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19];
    var W = new Uint32Array(64);
    for (var off = 0; off < padded.length; off += 64) {
      var i;
      for (i = 0; i < 16; i++) W[i] = view.getUint32(off + i * 4, false);
      for (i = 16; i < 64; i++) {
        var x = W[i - 15], y = W[i - 2];
        var s0 = ((x >>> 7) | (x << 25)) ^ ((x >>> 18) | (x << 14)) ^ (x >>> 3);
        var s1 = ((y >>> 17) | (y << 15)) ^ ((y >>> 19) | (y << 13)) ^ (y >>> 10);
        W[i] = (W[i - 16] + s0 + W[i - 7] + s1) >>> 0;
      }
      var a = H[0], b = H[1], c = H[2], d = H[3], e = H[4], f = H[5], g = H[6], h = H[7];
      for (i = 0; i < 64; i++) {
        var S1 = ((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7));
        var t1 = (h + S1 + ((e & f) ^ (~e & g)) + K256[i] + W[i]) >>> 0;
        var S0 = ((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10));
        var t2 = (S0 + ((a & b) ^ (a & c) ^ (b & c))) >>> 0;
        h = g; g = f; f = e; e = (d + t1) >>> 0; d = c; c = b; b = a; a = (t1 + t2) >>> 0;
      }
      H[0] = (H[0] + a) >>> 0; H[1] = (H[1] + b) >>> 0; H[2] = (H[2] + c) >>> 0; H[3] = (H[3] + d) >>> 0;
      H[4] = (H[4] + e) >>> 0; H[5] = (H[5] + f) >>> 0; H[6] = (H[6] + g) >>> 0; H[7] = (H[7] + h) >>> 0;
    }
    var hex = "";
    for (var j = 0; j < 8; j++) hex += ("00000000" + H[j].toString(16)).slice(-8);
    if (hashCache.size > 5000) hashCache.clear();
    hashCache.set(str, hex);
    return hex;
  }

  // ---------------------------------------------------------------------------
  // Applying / restoring translations
  // ---------------------------------------------------------------------------
  var runRecords = [];     // structural replacements
  var attrRecords = [];    // { el, name, original, translated }
  var titleRecord = null;
  var docState = null;     // original <html dir/lang>
  var currentLang = null;  // null = original language
  var currentRtl = false;
  var currentDict = null;
  var missing = {};        // skeletons seen without translation (for reporting)

  function attrRecordOf(el, name) {
    for (var i = 0; i < attrRecords.length; i++) {
      if (attrRecords[i].el === el && attrRecords[i].name === name) return attrRecords[i];
    }
    return null;
  }

  function leadingWs(s) { var m = /^\s+/.exec(s); return m ? m[0] : ""; }
  function trailingWs(s) { var m = /\s+$/.exec(s); return m ? m[0] : ""; }

  /** Turns a translated skeleton into DOM nodes, re-using the original inline elements. */
  function buildFromSkeleton(translated, map, savedChildren) {
    var frag = document.createDocumentFragment();
    var stack = [frag];
    var used = {};
    var re = /<(\/?)g(\d+)>|([^<]+)|(<)/g;
    var m;
    while ((m = re.exec(translated))) {
      var top = stack[stack.length - 1];
      if (m[3] !== undefined || m[4] !== undefined) {
        var t = document.createTextNode(unescapeText(m[3] !== undefined ? m[3] : "<"));
        owned.add(t);
        top.appendChild(t);
      } else {
        var k = m[2];
        var entry = map[k];
        if (!entry) continue;
        if (m[1] === "/") {
          if (!entry.atom && stack.length > 1 && stack[stack.length - 1] === entry.el) stack.pop();
          continue;
        }
        if (used[k]) continue;
        used[k] = true;
        if (entry.atom) {
          top.appendChild(entry.el);
        } else {
          var el = entry.el;
          savedChildren.push({ el: el, children: Array.prototype.slice.call(el.childNodes) });
          while (el.firstChild) el.removeChild(el.firstChild);
          owned.add(el);
          top.appendChild(el);
          stack.push(el);
        }
      }
    }
    return frag;
  }

  function applyRun(seg, translated) {
    var nodes = seg.nodes;
    var container = seg.container;
    if (!nodes.length || nodes[0].parentNode !== container) return;
    var firstText = "", lastText = "";
    for (var i = 0; i < nodes.length; i++) if (nodes[i].nodeType === 3) { firstText = nodes[i].nodeValue; break; }
    for (var j = nodes.length - 1; j >= 0; j--) if (nodes[j].nodeType === 3) { lastText = nodes[j].nodeValue; break; }
    var lead = nodes[0].nodeType === 3 ? leadingWs(firstText) : "";
    var trail = nodes[nodes.length - 1].nodeType === 3 ? trailingWs(lastText) : "";

    // Fast path: a single text node -> change it in place (keeps framework references).
    var textNodes = nodes.filter(function (n) { return n.nodeType === 3 && (n.nodeValue || "").trim(); });
    if (nodes.every(function (n) { return n.nodeType === 3; }) && textNodes.length === 1 && !/<g\d+>/.test(translated)) {
      var node = textNodes[0];
      var rec = { type: "text", node: node, original: node.nodeValue, translated: "" };
      rec.translated = leadingWs(node.nodeValue) + unescapeText(translated) + trailingWs(node.nodeValue);
      node.nodeValue = rec.translated;
      textRecords.set(node, rec);
      runRecords.push(rec);
      return;
    }

    var marker = document.createTextNode("");
    owned.add(marker);
    container.insertBefore(marker, nodes[0]);
    for (var r = 0; r < nodes.length; r++) if (nodes[r].parentNode === container) container.removeChild(nodes[r]);
    var saved = [];
    var frag = buildFromSkeleton(translated, seg.map, saved);
    if (lead) { var l = document.createTextNode(lead); owned.add(l); frag.insertBefore(l, frag.firstChild); }
    if (trail) { var tr = document.createTextNode(trail); owned.add(tr); frag.appendChild(tr); }
    var inserted = Array.prototype.slice.call(frag.childNodes);
    container.insertBefore(frag, marker);
    runRecords.push({ type: "run", container: container, marker: marker, originalNodes: nodes, inserted: inserted, saved: saved });
  }

  function restoreAll() {
    restoreImages();
    for (var i = runRecords.length - 1; i >= 0; i--) {
      var rec = runRecords[i];
      if (rec.type === "text") {
        if (rec.node.nodeValue === rec.translated) rec.node.nodeValue = rec.original;
        textRecords.delete(rec.node);
        continue;
      }
      var container = rec.marker.parentNode;
      for (var s = 0; s < rec.saved.length; s++) {
        var el = rec.saved[s].el;
        while (el.firstChild) el.removeChild(el.firstChild);
        for (var c = 0; c < rec.saved[s].children.length; c++) el.appendChild(rec.saved[s].children[c]);
        owned.delete(el);
      }
      if (!container) continue; // host page removed this content meanwhile
      for (var n = 0; n < rec.inserted.length; n++) {
        if (rec.inserted[n].parentNode === container) container.removeChild(rec.inserted[n]);
      }
      for (var o = 0; o < rec.originalNodes.length; o++) container.insertBefore(rec.originalNodes[o], rec.marker);
      container.removeChild(rec.marker);
    }
    runRecords = [];
    for (var a = 0; a < attrRecords.length; a++) {
      var ar = attrRecords[a];
      if (ar.el.getAttribute(ar.name) === ar.translated) ar.el.setAttribute(ar.name, ar.original);
    }
    attrRecords = [];
    if (titleRecord) {
      if (document.title === titleRecord.translated) document.title = titleRecord.original;
      titleRecord = null;
    }
    if (docState) {
      setOrRemove(document.documentElement, "dir", docState.dir);
      setOrRemove(document.documentElement, "lang", docState.lang);
    }
  }

  function setOrRemove(el, name, value) {
    if (value === null) el.removeAttribute(name); else el.setAttribute(name, value);
  }

  /** Translates the segments under root; returns { found, applied, missing } counts. */
  function translateRoot(root) {
    var stats = { found: 0, applied: 0, missing: 0, missingSegs: [] };
    if (!currentDict) return stats;
    var segments = collectSegments(root);
    stats.found = segments.length;
    for (var i = 0; i < segments.length; i++) {
      var seg = segments[i];
      var translated = currentDict[sha256(seg.skeleton)];
      if (!translated) { missing[seg.skeleton] = true; stats.missing++; stats.missingSegs.push(seg); continue; }
      stats.applied++;
      if (seg.kind === "attr") {
        var original = seg.el.getAttribute(seg.name);
        var value = unescapeText(translated);
        attrRecords.push({ el: seg.el, name: seg.name, original: original, translated: value });
        seg.el.setAttribute(seg.name, value);
      } else {
        applyRun(seg, translated);
      }
    }
    return stats;
  }

  function translateTitle() {
    var original = document.title;
    var skel = normalize(escapeText(original || ""));
    if (!skel) return;
    var t = currentDict[sha256(skel)];
    if (!t) { missing[skel] = true; return; }
    titleRecord = { original: original, translated: unescapeText(t) };
    document.title = titleRecord.translated;
  }

  // ---------------------------------------------------------------------------
  // MutationObserver (dynamic content) without feedback loops
  // ---------------------------------------------------------------------------
  var observer = null;
  var pendingRoots = new Set();
  var flushTimer = null;

  function paused(fn) {
    if (observer) observer.disconnect();
    try { fn(); } finally {
      if (observer && observeChanges && document.body) {
        observer.observe(document.body, {
          childList: true, subtree: true, characterData: true,
          attributes: true, attributeFilter: TEXT_ATTRIBUTES.concat(["value", "hidden"])
        });
      }
    }
  }

  function blockAncestor(node) {
    var el = node.nodeType === 1 ? node : node.parentElement;
    while (el && el !== document.body && el.parentElement && INLINE_TAGS[tagOf(el)]) el = el.parentElement;
    return el;
  }

  function onMutations(list) {
    if (!currentDict) return;
    for (var i = 0; i < list.length; i++) {
      var m = list[i];
      if (m.type === "characterData") {
        var rec = textRecords.get(m.target);
        if (rec && m.target.nodeValue === rec.translated) continue;
        if (rec) { // host changed a translated text node: adopt the new original
          rec.original = m.target.nodeValue;
          rec.translated = null;
          textRecords.delete(m.target);
        }
        if (owned.has(m.target)) continue;
      } else if (m.type === "attributes") {
        if (m.attributeName === "hidden" && (m.target.hidden || m.target.tagName !== "SECTION")) continue;
        var ar = attrRecordOf(m.target, m.attributeName);
        if (ar && m.target.getAttribute(m.attributeName) === ar.translated) continue;
        if (ar) attrRecords.splice(attrRecords.indexOf(ar), 1);
      }
      var root = blockAncestor(m.target);
      if (root && !(root.closest && root.closest("#" + ROOT_ID))) pendingRoots.add(root);
    }
    if (pendingRoots.size && !flushTimer) {
      flushTimer = setTimeout(function () {
        flushTimer = null;
        var roots = Array.from(pendingRoots);
        pendingRoots.clear();
        var applied = 0, notFound = 0, missingSegs = [];
        paused(function () {
          for (var r = 0; r < roots.length; r++) {
            if (!roots[r].isConnected) continue;
            var st = translateRoot(roots[r]);
            applied += st.applied;
            notFound += st.missing;
            missingSegs = missingSegs.concat(st.missingSegs);
          }
          if (currentLang) translateImages(currentLang, currentRtl);
        });
        if (missingSegs.length && currentLang) fillMissing(currentLang, missingSegs, switchToken);
        if (applied || notFound) {
          log("New content appeared on the page: translated " + applied + " text item(s)" + (notFound ? ", " + notFound + " without a translation yet" : "") + ".");
        }
        scheduleMissingReport();
      }, 120);
    }
  }

  // ---------------------------------------------------------------------------
  // API
  // ---------------------------------------------------------------------------
  function getJSON(url) {
    return fetch(url, { credentials: "omit", mode: "cors" }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok) throw new Error(data.error || "HTTP " + res.status);
        return data;
      });
    });
  }

  var dictCache = {};
  function languageVersion(lang) {
    var langs = (config && config.languages) || [];
    for (var i = 0; i < langs.length; i++) if (langs[i].code === lang) return langs[i].version || "0";
    return "0";
  }
  /**
   * Language and version are part of the URL path, so every language (and
   * every update) has its own cache entry at the CDN and in the browser.
   */
  function loadDictionary(lang) {
    if (config.widget && config.widget.onDeviceOnly) {
      var language = langByCode(lang);
      return Promise.resolve({ dictionary: {}, isRtl: !!(language && language.rtl) });
    }
    if (preset) {
      var embedded = preset.dictionaries && preset.dictionaries[lang];
      if (embedded) {
        log("Using " + (embedded.translationsCount || 0) + " " + langLabel(lang) + " translations embedded in this script.");
        return Promise.resolve(embedded);
      }
      return Promise.reject(new Error("This script has no embedded translations for '" + lang + "'"));
    }
    var version = languageVersion(lang);
    var memKey = lang + "@" + version;
    if (dictCache[memKey]) {
      log("Using " + langLabel(lang) + " translations already loaded on this page (" + dictCache[memKey].translationsCount + " items).");
      return Promise.resolve(dictCache[memKey]);
    }
    var cacheKey = "weblingo:dict:" + projectKey + ":" + memKey;
    try {
      var raw = sessionStorage.getItem(cacheKey);
      if (raw) {
        var parsed = JSON.parse(raw);
        if (parsed && parsed.targetLanguage === lang) {
          dictCache[memKey] = parsed;
          log("Loaded " + parsed.translationsCount + " " + langLabel(lang) + " translations from this browser's cache (version " + version + ").");
          return Promise.resolve(parsed);
        }
      }
    } catch (e) { /* storage unavailable */ }
    var url = apiBase + "/api/widget/p/" + encodeURIComponent(projectKey) + "/t/" + encodeURIComponent(lang) + "/" + encodeURIComponent(version);
    var t0 = performance.now();
    log("Downloading " + langLabel(lang) + " translations…", url);
    return getJSON(url).then(function (data) {
      // Never apply a dictionary for a different language than requested.
      if (data.targetLanguage !== lang) throw new Error("Received translations for '" + data.targetLanguage + "' instead of '" + lang + "'");
      log("Downloaded " + data.translationsCount + " " + langLabel(lang) + " translations in " + since(t0) + ".");
      dictCache[memKey] = data;
      try { sessionStorage.setItem(cacheKey, JSON.stringify(data)); } catch (e) { /* quota */ }
      return data;
    });
  }

  var reportTimer = null;
  var reported = {};
  function scheduleMissingReport() {
    if (!reportMissing || reportTimer || !apiBase || (config.widget && config.widget.onDeviceOnly)) return;
    reportTimer = setTimeout(function () {
      reportTimer = null;
      var list = [];
      for (var s in missing) if (!reported[s] && list.length < 50) { list.push(s); reported[s] = true; }
      missing = {};
      if (!list.length) return;
      log("Reporting " + list.length + " text item(s) with no translation yet to the WebLingo dashboard.", list);
      fetch(apiBase + "/api/widget/missing", {
        method: "POST",
        mode: "cors",
        credentials: "omit",
        headers: { "Content-Type": "text/plain" }, // simple request: no CORS preflight
        body: JSON.stringify({ key: projectKey, url: location.origin + location.pathname, strings: list })
      }).then(function (res) {
        if (!res.ok) log("Untranslated text report was not accepted (HTTP " + res.status + ").");
      }).catch(function () { /* reporting is best-effort */ });
    }, 3000);
  }

  // ---------------------------------------------------------------------------
  // Instant fill-in with Chrome's on-device Translator API
  // ---------------------------------------------------------------------------
  var chromeTranslators = {};   // lang -> Promise<translator|null>
  var instantCache = {};        // lang -> { skeleton: translation }

  function chromeApi() {
    return instant && typeof self !== "undefined" && "Translator" in self && self.isSecureContext ? self.Translator : null;
  }
  function chromeCode(code) {
    var c = code.toLowerCase();
    return c === "zh-tw" ? "zh-Hant" : c === "pt-br" ? "pt" : c === "nb" ? "no" : c;
  }
  function timeout(p, ms, fallback) {
    return Promise.race([p.catch(function () { return fallback; }), new Promise(function (r) { setTimeout(function () { r(fallback); }, ms); })]);
  }
  /** Starts creating the translator; call it straight from the visitor's click (model downloads need one). */
  function prepareInstant(lang) {
    var T = chromeApi();
    if (!T || !config || lang === config.sourceLanguage || chromeTranslators[lang]) return;
    var opts = { sourceLanguage: chromeCode(config.sourceLanguage), targetLanguage: chromeCode(lang) };
    var p;
    try { p = T.create(opts).catch(function () { return null; }); } catch (e) { p = Promise.resolve(null); }
    chromeTranslators[lang] = timeout(
      timeout(T.availability(opts), 4000, "unavailable").then(function (a) {
        if (a === "unavailable") return null;
        if (a !== "available") log("Chrome is downloading its " + langLabel(lang) + " model for instant translation (first time only)…");
        return p;
      }),
      60000,
      null
    );
  }
  function sameTags(source, translated) {
    var tags = function (x) { return (x.match(/<\/?g\d+>/g) || []).sort().join(","); };
    return tags(source) === tags(translated) && !/<(?!\/?g\d+>)[a-z\/!]/i.test(translated);
  }
  // ---------------------------------------------------------------------------
  // Live translation: text on this page without a translation (a page that was
  // not scanned, news added later) is sent to the WebLingo server, which
  // translates and saves it. What it cannot do falls back to Chrome on-device.
  // ---------------------------------------------------------------------------
  var liveDisabled = false;

  function applySegment(seg, text) {
    if (seg.kind === "attr") {
      if (!seg.el.isConnected) return;
      var value = unescapeText(text);
      attrRecords.push({ el: seg.el, name: seg.name, original: seg.el.getAttribute(seg.name), translated: value });
      seg.el.setAttribute(seg.name, value);
    } else if (seg.nodes.length && seg.nodes[0].parentNode === seg.container) {
      applyRun(seg, text);
    }
  }

  function liveTranslate(lang, segs, token) {
    if (!apiBase || liveDisabled || !segs.length) return Promise.resolve(segs);
    var groups = {};
    segs.forEach(function (seg) { (groups[seg.skeleton] = groups[seg.skeleton] || []).push(seg); });
    var keys = Object.keys(groups).slice(0, 400);
    var batches = [];
    for (var i = 0; i < keys.length; i += 40) batches.push(keys.slice(i, i + 40));
    var t0 = performance.now(), got = 0, limited = false;
    log("Translating " + keys.length + " text item(s) that are new on this page…");
    var chain = Promise.resolve();
    batches.forEach(function (batch) {
      chain = chain.then(function () {
        if (token !== switchToken || currentLang !== lang || liveDisabled) return;
        return fetch(apiBase + "/api/widget/translate", {
          method: "POST", mode: "cors", credentials: "omit",
          headers: { "Content-Type": "text/plain" }, // simple request: no CORS preflight
          body: JSON.stringify({ key: projectKey, lang: lang, url: location.origin + location.pathname, strings: batch })
        }).then(function (res) {
          return res.json().catch(function () { return {}; }).then(function (d) { if (!res.ok) throw new Error(d.error || "HTTP " + res.status); return d; });
        }).then(function (d) {
          if (d.disabled) { liveDisabled = true; return; }
          if (d.limited) limited = true;
          var dict = d.dictionary || {};
          if (token !== switchToken || currentLang !== lang) return;
          paused(function () {
            batch.forEach(function (skel) {
              var h = sha256(skel), t = dict[h];
              if (!t) return;
              currentDict[h] = t;
              groups[skel].forEach(function (seg) { applySegment(seg, t); });
              got++;
            });
          });
        });
      });
    });
    return chain.catch(function (err) {
      log("Live translation is unavailable (" + (err && err.message ? err.message : err) + ").");
    }).then(function () {
      if (got) log("Translated and saved " + got + " new text item(s) in " + since(t0) + ". Next visitors get them instantly.");
      if (limited) log("Today's live translation limit for this website was reached; the rest stays in the original language until tomorrow or the next scan.");
      return segs.filter(function (seg) { return !currentDict || !currentDict[sha256(seg.skeleton)]; });
    });
  }

  function fillMissing(lang, segs, token) {
    if (config.widget && config.widget.onDeviceOnly) return fillInstantly(lang, segs, token);
    return liveTranslate(lang, segs, token).then(function (left) {
      if (left.length && token === switchToken && currentLang === lang) return fillInstantly(lang, left, token);
    });
  }

  /** Translates segments that have no approved translation, on this device, then applies them. */
  function fillInstantly(lang, segs, token) {
    if (!segs.length || !chromeApi()) return Promise.resolve();
    prepareInstant(lang);
    var started = performance.now();
    return chromeTranslators[lang].then(function (tr) {
      if (!tr) { log("Instant translation into " + langLabel(lang) + " is not available in this browser; " + segs.length + " item(s) stay in the original language."); return; }
      var cache = instantCache[lang] || (instantCache[lang] = {});
      var done = [];
      var chain = Promise.resolve();
      segs.forEach(function (seg) {
        chain = chain.then(function () {
          if (token !== switchToken || currentLang !== lang) return;
          if (cache[seg.skeleton]) { done.push({ seg: seg, text: cache[seg.skeleton] }); return; }
          var tagged = /<g\d+>/.test(seg.skeleton);
          var input = tagged ? seg.skeleton : unescapeText(seg.skeleton);
          return timeout(tr.translate(input), 15000, "").then(function (out) {
            out = (out || "").trim();
            if (!out || (tagged && !sameTags(seg.skeleton, out))) return;
            var text = tagged ? out : escapeText(out);
            cache[seg.skeleton] = text;
            done.push({ seg: seg, text: text });
          });
        });
      });
      return chain.then(function () {
        if (token !== switchToken || currentLang !== lang || !done.length) return;
        paused(function () {
          done.forEach(function (d) {
            var seg = d.seg;
            if (seg.kind === "attr") {
              if (!seg.el.isConnected) return;
              var value = unescapeText(d.text);
              attrRecords.push({ el: seg.el, name: seg.name, original: seg.el.getAttribute(seg.name), translated: value });
              seg.el.setAttribute(seg.name, value);
            } else if (seg.nodes.length && seg.nodes[0].parentNode === seg.container) {
              applyRun(seg, d.text);
            }
          });
        });
        log("Instantly translated " + done.length + " of " + segs.length + " item(s) without an approved translation, using Chrome on this device (" + since(started) + "). These are not reviewed.");
      });
    });
  }

  // ---------------------------------------------------------------------------
  // Language switching
  // ---------------------------------------------------------------------------
  var config = null;
  function matchesPathScope(url) {
    var scope = config && config.pathScope;
    if (!scope || designMode) return true;
    try {
      var path = decodeURIComponent(url.pathname).replace(/\/$/, "");
      return path === scope || path.indexOf(scope + "/") === 0;
    } catch (err) {
      return false;
    }
  }

  var switchToken = 0;
  function langLabel(code) {
    var langs = (config && config.languages) || [];
    for (var i = 0; i < langs.length; i++) if (langs[i].code === code) return langs[i].name + " (" + code + ")";
    return code;
  }

  function setLanguage(lang, reason) {
    if (config && config.widget && config.widget.onDeviceOnly && lang !== config.sourceLanguage && !chromeApi()) {
      ui.setError("On-device translation requires a browser with Chrome’s Translator API.");
      return Promise.resolve();
    }
    if (!config) return Promise.resolve();
    var isSource = lang === config.sourceLanguage;
    if ((isSource && currentLang === null) || lang === currentLang) {
      log(langLabel(lang) + " is already shown; nothing to do.");
      return Promise.resolve();
    }
    var token = ++switchToken;
    var t0 = performance.now();
    log("Switching to " + langLabel(lang) + (reason ? " (" + reason + ")" : "") + "…");
    ui.setBusy(true);
    var job = isSource ? Promise.resolve(null) : loadDictionary(lang);
    return job.then(function (data) {
      // A newer choice was made while this one was loading: ignore this one.
      if (token !== switchToken) {
        log("Skipped " + langLabel(lang) + ": a newer language was chosen while it was loading.");
        return;
      }
      var stats = null;
      var hadTranslation = currentLang !== null;
      paused(function () {
        restoreAll();
        currentDict = null;
        currentLang = null;
        if (!data) return;
        if (!docState) docState = { dir: document.documentElement.getAttribute("dir"), lang: document.documentElement.getAttribute("lang") };
        currentDict = data.dictionary || {};
        currentLang = lang;
        document.documentElement.setAttribute("lang", lang);
        document.documentElement.setAttribute("dir", data.isRtl ? "rtl" : "ltr");
        translateTitle();
        stats = translateRoot(document.body);
        currentRtl = !!data.isRtl;
        stats.images = translateImages(lang, currentRtl);
      });
      if (!data) {
        log((hadTranslation ? "Restored the original " : "Showing the original ") + langLabel(lang) + " page in " + since(t0) + ".");
      } else {
        log(
          "Translated the page into " + langLabel(lang) + " in " + since(t0) + ": " + stats.applied + " of " + stats.found +
            " text items" + (stats.missing ? " (" + stats.missing + " have no approved translation yet and stay in the original language)" : "") +
            ". Direction: " + (data.isRtl ? "right-to-left" : "left-to-right") + "."
        );
        if (stats.missingSegs.length) fillMissing(lang, stats.missingSegs, token);
      }
      if (!testMode && !designMode) { try { localStorage.setItem(STORAGE_KEY, lang); } catch (e) { /* storage unavailable */ } }
      ui.setCurrent(lang);
      ui.setError("");
      scheduleMissingReport();
    }).catch(function (err) {
      if (token !== switchToken) return;
      logError("Could not load " + langLabel(lang) + " translations:", err);
      ui.setError("Translation is unavailable right now.");
    }).then(function () { if (token === switchToken) ui.setBusy(false); });
  }

  // ---------------------------------------------------------------------------
  // Text inside images
  //
  // config.images lists images whose text the tool read (OCR): per line its
  // box in image pixels, background + text colour, and the line's hash in the
  // dictionary. "swap" holds translated images uploaded per language, which
  // replace the image instead of drawing over it.
  // ---------------------------------------------------------------------------
  var imageIndex = null;
  var imageRecords = [];   // { img, src, srcset } swapped images
  var overlays = [];       // { el, img, entry, place }
  var overlayResize = null;

  function absUrl(u) { try { return new URL(u, location.href).href; } catch (e) { return u || ""; } }

  function imageEntryFor(img) {
    if (!imageIndex) {
      imageIndex = {};
      ((config && config.images) || []).forEach(function (e) { imageIndex[absUrl(e.url)] = e; });
    }
    var candidates = [img.currentSrc, img.src, img.getAttribute("src"), img.getAttribute("data-src"), img.getAttribute("data-lazy-src")];
    for (var i = 0; i < candidates.length; i++) {
      if (candidates[i] && imageIndex[absUrl(candidates[i])]) return imageIndex[absUrl(candidates[i])];
    }
    return null;
  }

  function restoreImages() {
    for (var i = 0; i < imageRecords.length; i++) {
      var r = imageRecords[i];
      if (r.srcset !== null) r.img.setAttribute("srcset", r.srcset);
      r.img.setAttribute("src", r.src);
      owned.delete(r.img);
    }
    imageRecords = [];
    for (var j = 0; j < overlays.length; j++) if (overlays[j].el.parentNode) overlays[j].el.parentNode.removeChild(overlays[j].el);
    overlays = [];
  }

  function fitText(div, maxPx) {
    var size = Math.max(7, maxPx);
    div.style.fontSize = size + "px";
    for (var n = 0; n < 14 && (div.scrollWidth > div.clientWidth + 1 || div.scrollHeight > div.clientHeight + 1) && size > 7; n++) {
      size = Math.max(7, size * 0.88);
      div.style.fontSize = size + "px";
    }
  }

  function overlayFor(img, entry, lang, isRtl) {
    var boxes = entry.lines.filter(function (l) { return currentDict && currentDict[l.h]; });
    if (!boxes.length) return 0;
    var el = document.createElement("div");
    el.setAttribute("translate", "no");
    el.setAttribute("data-no-translate", "");
    el.setAttribute("aria-hidden", "true");
    el.className = "weblingo-image-text";
    el.style.cssText = "position:absolute;pointer-events:none;z-index:2147482000;overflow:hidden;margin:0;padding:0;";
    owned.add(el);
    var parts = boxes.map(function (b) {
      var d = document.createElement("div");
      d.textContent = unescapeText(currentDict[b.h]);
      d.dir = isRtl ? "rtl" : "ltr";
      d.lang = lang;
      d.style.cssText = "position:absolute;display:flex;align-items:center;justify-content:center;text-align:center;white-space:" + ((b.n || 1) > 1 ? "normal" : "nowrap") + ";overflow:hidden;overflow-wrap:anywhere;" +
        "line-height:1.1;font-family:system-ui,-apple-system,'Segoe UI',Roboto,'Noto Sans','Noto Sans Arabic',sans-serif;border-radius:2px;" +
        "background:" + b.bg + ";color:" + b.fg + ";font-weight:" + (b.b ? "700" : "500") + ";";
      el.appendChild(d);
      return { d: d, b: b };
    });
    function place() {
      var r = img.getBoundingClientRect();
      if (!r.width || !r.height || !img.isConnected) { el.style.display = "none"; return; }
      var natural = entry.w || img.naturalWidth || r.width;
      var naturalH = entry.h || img.naturalHeight || r.height;
      var sx = r.width / natural, sy = r.height / naturalH;
      el.style.display = "block";
      el.style.left = r.left + window.scrollX + "px";
      el.style.top = r.top + window.scrollY + "px";
      el.style.width = r.width + "px";
      el.style.height = r.height + "px";
      parts.forEach(function (p) {
        var pad = 2;
        p.d.style.left = Math.max(0, p.b.x * sx - pad) + "px";
        p.d.style.top = Math.max(0, p.b.y * sy - pad) + "px";
        p.d.style.width = p.b.w * sx + pad * 2 + "px";
        p.d.style.height = p.b.ht * sy + pad * 2 + "px";
        fitText(p.d, (p.b.ht * sy / (p.b.n || 1)) * 0.82);
      });
    }
    document.body.appendChild(el);
    overlays.push({ el: el, img: img, place: place });
    if (img.complete) place(); else img.addEventListener("load", place, { once: true });
    return boxes.length;
  }

  /** Swaps or overlays every known image for the current language. */
  function translateImages(lang, isRtl) {
    if (!lang || !config || !(config.images || []).length) return 0;
    var done = 0;
    var imgs = document.querySelectorAll("img");
    for (var i = 0; i < imgs.length; i++) {
      var img = imgs[i];
      if (owned.has(img) || (img.closest && img.closest("#" + ROOT_ID))) continue;
      if (overlays.some(function (o) { return o.img === img; })) continue;
      var entry = imageEntryFor(img);
      if (!entry) continue;
      var swap = entry.swap && entry.swap[lang];
      if (swap) {
        imageRecords.push({ img: img, src: img.getAttribute("src"), srcset: img.getAttribute("srcset") });
        owned.add(img);
        img.removeAttribute("srcset");
        img.setAttribute("src", swap);
        done++;
      } else if (overlayFor(img, entry, lang, isRtl)) {
        done++;
      }
    }
    if (overlays.length && !overlayResize) {
      overlayResize = function () { overlays.forEach(function (o) { o.place(); }); };
      window.addEventListener("resize", overlayResize);
      window.addEventListener("load", overlayResize);
      setInterval(function () { if (overlays.length) overlayResize(); }, 1500); // layout shifts (fonts, sliders)
    }
    if (done) log("Translated the text in " + done + " image(s).");
    return done;
  }

  // ---------------------------------------------------------------------------
  // "Use the site's own switcher" (mode = external)
  //
  // No WebLingo button. Clicks (and <select> changes) inside the site's own
  // switcher are taken over: the language of the clicked item is worked out
  // from its attributes, link or text, and WebLingo translates the page.
  // ---------------------------------------------------------------------------
  var externalLanguages = [];
  var removed = false;

  function langFromValue(value) {
    if (!value) return null;
    var v = String(value).trim().toLowerCase();
    var codes = externalLanguages.map(function (l) { return l.code; });
    if (codes.indexOf(v) !== -1) return v;
    var base = v.split(/[-_]/)[0];
    if (codes.indexOf(base) !== -1) return base;
    for (var i = 0; i < externalLanguages.length; i++) {
      var l = externalLanguages[i];
      if (v === String(l.name).toLowerCase() || v === String(l.nativeName || "").toLowerCase()) return l.code;
    }
    return null;
  }

  /** The language an element of the site's switcher stands for, or null. */
  function langOfElement(el) {
    var attrs = ["data-weblingo-lang", "data-lang", "data-language", "data-gt-lang", "hreflang", "lang", "value", "data-value", "data-code"];
    for (var i = 0; i < attrs.length; i++) {
      var found = langFromValue(el.getAttribute && el.getAttribute(attrs[i]));
      if (found) return found;
    }
    var onclick = el.getAttribute && (el.getAttribute("onclick") || "");
    var m = /\|([a-z]{2,3}(?:-[a-z]{2,4})?)['"]/i.exec(onclick) || /googtrans\([a-z-]+\|([a-z-]+)\)/i.exec(el.getAttribute && el.getAttribute("href") || "");
    if (m && langFromValue(m[1])) return langFromValue(m[1]);
    var href = el.getAttribute && el.getAttribute("href");
    if (href && href.charAt(0) !== "#") {
      try {
        var u = new URL(href, location.href);
        var q = u.searchParams.get("lang") || u.searchParams.get("language") || u.searchParams.get("locale");
        if (langFromValue(q)) return langFromValue(q);
        var seg = (u.pathname.split("/")[1] || "");
        if (/^[a-z]{2}(-[a-z]{2,4})?$/i.test(seg) && langFromValue(seg)) return langFromValue(seg);
        if (u.pathname === "/" && u.origin === location.origin) return config.sourceLanguage; // "home" = original language
      } catch (e) { /* not a URL */ }
    }
    var text = (el.textContent || "").replace(/\s+/g, " ").trim();
    if (text && text.length <= 40) {
      var byText = langFromValue(text);
      if (byText) return byText;
      var lower = text.toLowerCase();
      for (var j = 0; j < externalLanguages.length; j++) {
        var l = externalLanguages[j];
        if (lower.indexOf(String(l.name).toLowerCase()) !== -1 || (l.nativeName && lower.indexOf(String(l.nativeName).toLowerCase()) !== -1)) return l.code;
      }
    }
    var title = el.getAttribute && (el.getAttribute("title") || el.getAttribute("aria-label") || el.getAttribute("alt"));
    return langFromValue(title);
  }

  function externalRoots() {
    if (!settings.externalSelector) return [];
    try {
      var nodes = document.querySelectorAll(settings.externalSelector);
      if (!nodes.length && /^[a-zA-Z_][\w-]*$/.test(settings.externalSelector)) {
        var byId = document.getElementById(settings.externalSelector);
        if (byId) return [byId];
      }
      return Array.prototype.slice.call(nodes);
    }
    catch (e) { logError("Invalid switcher selector \"" + settings.externalSelector + "\"."); return []; }
  }

  function inExternal(node) {
    var roots = externalRoots();
    for (var i = 0; i < roots.length; i++) if (roots[i] === node || roots[i].contains(node)) return true;
    return false;
  }

  function connectExternal(languages, done) {
    externalLanguages = languages;
    var tries = 0;
    (function attempt() {
      if (removed) return;
      var roots = externalRoots();
      if (!roots.length && ++tries < 25) return setTimeout(attempt, 200);
      if (!roots.length) {
        logError("The site's language switcher (\"" + settings.externalSelector + "\") was not found on this page, so the WebLingo button is shown instead.");
        settings.mode = "floating";
        return buildUI(languages, done);
      }
      if (roots.every(function (r) {
        return r.hasAttribute("data-weblingo-trigger") || (designMode && r.hasAttribute("data-weblingo-preview")) ||
          (roots.length === 1 && r.matches("button:not([data-lang]):not([data-weblingo-lang]):not([data-language]):not([data-code])") &&
           /language|lang[-_]?btn|lang[-_]?switch|select[-_]?lang|change[-_]?lang/i.test([r.id,r.className,r.title,r.getAttribute("aria-label")].join(" ")));
      })) {
        return buildUI(languages, done, true);
      }
      document.addEventListener("click", function (e) {
        if (removed || !config || !e.target || !e.target.closest) return;
        if (!inExternal(e.target)) return;
        // A dropdown opener can display the current language or a flag.
        // Leave opening to the template. Explicit choices outrank child labels.
        var choice = e.target.closest("[data-weblingo-lang]");
        if (choice && !inExternal(choice)) choice = null;
        var opener = e.target.closest("summary,select,button,a,[role=button],[aria-expanded],[aria-haspopup],[data-bs-toggle],[data-toggle]");
        if (!choice && opener && opener.matches("summary,select,[aria-expanded],[aria-haspopup],[data-bs-toggle],[data-toggle]")) return;
        for (var el = choice || e.target; el && el !== document.body; el = el.parentElement) {
          if (!inExternal(el)) break;
          if (!choice && el.querySelector("a,button,select,[data-weblingo-lang],[role=option]")) break;
          var lang = langOfElement(el);
          if (lang) {
            e.preventDefault();
            // Native menu buttons still need their handler to update the flag and close.
            if (!el.matches('button[type="button"][data-lang],button[type="button"][data-weblingo-lang]')) e.stopImmediatePropagation();
            log("The site's own switcher was used: " + langLabel(lang) + ".");
            prepareInstant(lang);
            setLanguage(lang, "chosen in the site's own switcher");
            return;
          }
          if (choice) break;
        }
      }, true);
      document.addEventListener("change", function (e) {
        var sel = e.target;
        if (removed || !sel || sel.tagName !== "SELECT" || !inExternal(sel)) return;
        var opt = sel.options[sel.selectedIndex];
        var lang = opt ? (langOfElement(opt) || langFromValue(sel.value)) : null;
        if (!lang) return;
        e.stopImmediatePropagation();
        setLanguage(lang, "chosen in the site's own switcher");
      }, true);
      var mapped = {};
      roots.forEach(function (r) {
        Array.prototype.forEach.call(r.querySelectorAll("a,button,option,li,[role=option],[data-lang],[hreflang]"), function (el) {
          var l = langOfElement(el);
          if (l) mapped[l] = true;
        });
      });
      var names = Object.keys(mapped);
      log("Connected to the site's own language switcher (\"" + settings.externalSelector + "\")" +
        (names.length ? ": found " + names.join(", ") + "." : ". Its items will be matched when clicked."));
      done();
    })();
  }

  // ---------------------------------------------------------------------------
  // Console test: keep working while you open other pages of the same site.
  // A console script is lost when the browser loads a new page, so in test
  // mode links to the same site are opened inside the tab instead: the new
  // page's content replaces the old one and the chosen language is applied.
  // ---------------------------------------------------------------------------
  var softNavBusy = false;

  function enableSoftNavigation() {
    document.addEventListener("click", function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target && e.target.closest ? e.target.closest("a[href]") : null;
      if (!a || (a.closest && a.closest("#" + ROOT_ID))) return;
      if ((a.target && a.target !== "_self") || a.hasAttribute("download")) return;
      var url;
      try { url = new URL(a.href, location.href); } catch (err) { return; }
      if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) return;
      if (!matchesPathScope(url)) return;
      if (url.pathname === location.pathname && url.search === location.search && url.hash) return; // same-page anchor
      if (/\.(pdf|jpe?g|png|gif|webp|svg|zip|docx?|xlsx?|pptx?|mp4|mp3)$/i.test(url.pathname)) return;
      e.preventDefault();
      softNavigate(url.href, true);
    });
    window.addEventListener("popstate", function () { softNavigate(location.href, false); });
    log("Test mode: links to other pages of this site open inside the test, so the language button stays. Reload the page to end the test.");
  }

  function mergeHead(doc) {
    var have = {};
    Array.prototype.forEach.call(document.querySelectorAll("link[rel~=stylesheet]"), function (l) { have[l.href] = true; });
    Array.prototype.forEach.call(doc.querySelectorAll("head link[rel~=stylesheet]"), function (l) {
      var href = absUrl(l.getAttribute("href"));
      if (!have[href]) { var n = document.createElement("link"); n.rel = "stylesheet"; n.href = href; document.head.appendChild(n); have[href] = true; }
    });
    var styles = {};
    Array.prototype.forEach.call(document.querySelectorAll("head style"), function (s) { styles[s.textContent] = true; });
    Array.prototype.forEach.call(doc.querySelectorAll("head style"), function (s) {
      if (!styles[s.textContent]) { var n = document.createElement("style"); n.textContent = s.textContent; document.head.appendChild(n); }
    });
  }

  function softNavigate(url, push) {
    if (softNavBusy) return;
    softNavBusy = true;
    var lang = currentLang;
    var t0 = performance.now();
    log("Opening " + url + " inside the test…");
    ui.setBusy(true);
    fetch(url, { credentials: "include" }).then(function (res) {
      var type = res.headers.get("content-type") || "";
      if (!res.ok || type.indexOf("html") === -1) throw new Error(res.ok ? "not an HTML page" : "HTTP " + res.status);
      return res.text().then(function (html) { return { html: html, finalUrl: res.url || url }; });
    }).then(function (page) {
      var doc = new DOMParser().parseFromString(page.html, "text/html");
      paused(function () {
        restoreAll();
        currentDict = null;
        currentLang = null;
        if (host && host.parentNode) host.parentNode.removeChild(host);
        mergeHead(doc);
        var body = document.body;
        Array.prototype.slice.call(body.attributes).forEach(function (a) { body.removeAttribute(a.name); });
        Array.prototype.forEach.call(doc.body.attributes, function (a) { body.setAttribute(a.name, a.value); });
        body.innerHTML = doc.body.innerHTML;
        // Lazy-loading normally done by the site's scripts (not re-run here).
        Array.prototype.forEach.call(body.querySelectorAll("img[data-src],img[data-lazy-src]"), function (img) {
          if (!img.getAttribute("src") || /^data:/.test(img.getAttribute("src"))) img.setAttribute("src", img.getAttribute("data-src") || img.getAttribute("data-lazy-src"));
        });
      });
      document.title = doc.title || document.title;
      if (docState) docState = { dir: doc.documentElement.getAttribute("dir"), lang: doc.documentElement.getAttribute("lang") };
      if (push) history.pushState({ weblingoTest: true }, "", page.finalUrl);
      var hash = new URL(page.finalUrl, location.href).hash;
      var target = hash ? document.getElementById(decodeURIComponent(hash.slice(1))) : null;
      if (target) target.scrollIntoView(); else window.scrollTo(0, 0);
      var finish = function () {
        softNavBusy = false;
        ui.setBusy(false);
        if (lang && lang !== config.sourceLanguage) setLanguage(lang, "kept while browsing the test");
        else ui.setCurrent(config.sourceLanguage);
        log("Opened " + location.pathname + " inside the test in " + since(t0) + ". (The site's own scripts are not re-run in test mode, so sliders or menus may not animate.)");
      };
      if (host && settings.mode === "external") document.body.appendChild(host);
      if (host && settings.mode !== "external") mount(finish); else finish();
    }).catch(function (err) {
      softNavBusy = false;
      log("Could not open the page inside the test (" + (err && err.message ? err.message : err) + "); opening it normally. Paste the console script again on the new page.");
      location.href = url;
    });
  }

  // ---------------------------------------------------------------------------
  // Language switcher UI (Shadow DOM: isolated from the host page's CSS)
  //
  // Placement (set per website in the tool):
  //  - floating: fixed on screen at one of 8 anchor points + pixel offsets,
  //    with an optional different anchor on phones (< 600 px wide).
  //  - inline:   inside / before / after any element of the site's template
  //    (CSS selector, default #weblingo-switcher). Falls back to floating if
  //    the element never appears.
  // ---------------------------------------------------------------------------
  var ui = { setBusy: function () {}, setCurrent: function () {}, setError: function () {} };
  var host = null;
  var mobileQuery = window.matchMedia ? window.matchMedia("(max-width: 600px)") : null;

  function safeColor(c) { return /^#[0-9a-f]{3,8}$|^rgb|^hsl|^[a-z]+$/i.test(c) ? c : "#2563eb"; }

  var LANGUAGE_FLAGS = {
    en: "🇺🇸", es: "🇪🇸", fr: "🇫🇷", de: "🇩🇪", ar: "🇸🇦", ur: "🇵🇰", zh: "🇨🇳", "zh-tw": "🇹🇼",
    it: "🇮🇹", pt: "🇵🇹", "pt-br": "🇧🇷", ru: "🇷🇺", ja: "🇯🇵", ko: "🇰🇷", hi: "🇮🇳", bn: "🇧🇩",
    tr: "🇹🇷", nl: "🇳🇱", pl: "🇵🇱", sv: "🇸🇪", da: "🇩🇰", nb: "🇳🇴", fi: "🇫🇮", he: "🇮🇱",
    fa: "🇮🇷", id: "🇮🇩", ms: "🇲🇾", th: "🇹🇭", vi: "🇻🇳", uk: "🇺🇦", el: "🇬🇷", cs: "🇨🇿",
    ro: "🇷🇴", hu: "🇭🇺", bg: "🇧🇬", sk: "🇸🇰", sw: "🇰🇪", tl: "🇵🇭", az: "🇦🇿", ca: "🇪🇸"
  };
  function flagFor(code) { return LANGUAGE_FLAGS[String(code || "").toLowerCase()] || "🌐"; }
  function langByCode(code) {
    var langs = (config && config.languages) || [];
    for (var i = 0; i < langs.length; i++) if (langs[i].code === code) return langs[i];
    return null;
  }
  /** A flag picture (flag images render on every system; emoji flags do not on Windows). */
  function flagNode(code) {
    var l = langByCode(code);
    if (l && l.flag) {
      var img = document.createElement("img");
      img.className = "fl";
      img.alt = "";
      img.setAttribute("aria-hidden", "true");
      img.src = l.flag;
      img.onerror = function () { var s = document.createElement("span"); s.textContent = flagFor(code); if (img.parentNode) img.parentNode.replaceChild(s, img); };
      return img;
    }
    var span = document.createElement("span");
    span.textContent = flagFor(code);
    return span;
  }

  function currentAnchor() {
    if (settings.mobilePosition && mobileQuery && mobileQuery.matches) return settings.mobilePosition;
    return settings.position;
  }

  /** Positions the floating host for the current anchor + offsets. */
  function placeFloating() {
    if (!host || host.getAttribute("data-mode") !== "floating") return;
    var anchor = currentAnchor();
    position = anchor;
    var parts = anchor.split("-");
    var v = parts[0], hz = parts[1];
    var x = settings.offsetX + "px", y = settings.offsetY + "px";
    var s = host.style;
    s.top = s.bottom = s.left = s.right = "auto";
    var tf = [];
    if (v === "top") s.top = y; else if (v === "bottom") s.bottom = y; else { s.top = "50%"; tf.push("translateY(-50%)"); }
    if (hz === "left") s.left = x; else if (hz === "right") s.right = x; else { s.left = "50%"; tf.push("translateX(-50%)"); }
    s.transform = tf.join(" ") || "none";
  }

  function findTarget(selector) {
    if (!selector) return null;
    try { return document.querySelector(selector); } catch (e) { logError("Invalid placement selector \"" + selector + "\"."); return null; }
  }

  /** Inserts the host into the page according to the placement settings. */
  function mount(done) {
    if (settings.mode === "inline") {
      var tries = 0;
      (function attempt() {
        if (removed) return;
        var target = findTarget(settings.selector);
        if (target) {
          host.setAttribute("data-mode", "inline");
          host.style.cssText = "all:initial;display:inline-block;position:relative;vertical-align:middle;z-index:2147483000;";
          if (settings.insert === "prepend") target.insertBefore(host, target.firstChild);
          else if (settings.insert === "before" && target.parentNode) target.parentNode.insertBefore(host, target);
          else if (settings.insert === "after" && target.parentNode) target.parentNode.insertBefore(host, target.nextSibling);
          else target.appendChild(host);
          log("Language button placed " + (settings.insert === "append" || settings.insert === "prepend" ? "inside" : settings.insert) + " \"" + settings.selector + "\".");
          return done();
        }
        // Templates often render menus late: keep looking for ~5 seconds.
        if (++tries < 25) return setTimeout(attempt, 200);
        logError("Placement element \"" + settings.selector + "\" was not found on this page, so the language button floats at " + settings.position + " instead.");
        floating();
        done();
      })();
      return;
    }
    floating();
    done();

    function floating() {
      host.setAttribute("data-mode", "floating");
      host.style.cssText = "all:initial;position:fixed;z-index:2147483000;";
      document.body.appendChild(host);
      placeFloating();
      if (mobileQuery && settings.mobilePosition) {
        var onChange = function () { placeFloating(); };
        if (mobileQuery.addEventListener) mobileQuery.addEventListener("change", onChange); else if (mobileQuery.addListener) mobileQuery.addListener(onChange);
      }
      log("Language button floating at " + currentAnchor() + " (" + settings.offsetX + "px, " + settings.offsetY + "px from the edge)" +
        (settings.mobilePosition ? "; on phones at " + settings.mobilePosition : "") + ".");
    }
  }

  /** Design mode (tool preview only): drag the button to choose its spot. */
  function enableDragging(button) {
    var dragging = false, moved = false, startX = 0, startY = 0, origin = null;
    button.style.cursor = "grab";
    button.addEventListener("pointerdown", function (e) {
      if (host.getAttribute("data-mode") !== "floating") return;
      dragging = true; moved = false; startX = e.clientX; startY = e.clientY;
      origin = host.getBoundingClientRect();
      button.setPointerCapture(e.pointerId);
      button.style.cursor = "grabbing";
    });
    button.addEventListener("pointermove", function (e) {
      if (!dragging) return;
      var dx = e.clientX - startX, dy = e.clientY - startY;
      if (!moved && Math.abs(dx) + Math.abs(dy) < 4) return;
      moved = true;
      var w = window.innerWidth, h = window.innerHeight;
      var left = Math.max(0, Math.min(w - origin.width, origin.left + dx));
      var top = Math.max(0, Math.min(h - origin.height, origin.top + dy));
      var cx = left + origin.width / 2, cy = top + origin.height / 2;
      var v = cy < h / 3 ? "top" : cy > (h * 2) / 3 ? "bottom" : "middle";
      var hz = cx < w / 3 ? "left" : cx > (w * 2) / 3 ? "right" : "center";
      if (v === "middle" && hz === "center") hz = cx < w / 2 ? "left" : "right";
      settings.position = v + "-" + hz;
      settings.mobilePosition = "";
      settings.offsetX = Math.round(hz === "left" ? left : hz === "right" ? w - left - origin.width : 0);
      settings.offsetY = Math.round(v === "top" ? top : v === "bottom" ? h - top - origin.height : 0);
      placeFloating();
    });
    function end(e) {
      if (!dragging) return;
      dragging = false;
      button.style.cursor = "grab";
      if (moved) {
        e.preventDefault();
        button.__wlSuppressClick = true;
        try {
          window.parent.postMessage({ type: "weblingo:position", position: settings.position, offsetX: settings.offsetX, offsetY: settings.offsetY }, "*");
        } catch (err) { /* not framed */ }
      }
    }
    button.addEventListener("pointerup", end);
    button.addEventListener("pointercancel", end);
  }

  function buildUI(languages, onReady, useTrigger) {
    host = document.createElement("div");
    host.id = ROOT_ID;
    host.setAttribute("translate", "no");
    var shadow = host.attachShadow ? host.attachShadow({ mode: "open" }) : host;
    var style = settings.style;
    var css =
      ":host{all:initial}" +
      "*{box-sizing:border-box;margin:0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,'Noto Sans','Noto Sans Arabic',sans-serif}" +
      ".wl{--accent:" + safeColor(accent) + ";--bg:#fff;--fg:#0f172a;--muted:#64748b;--line:#e2e8f0;--hover:#f1f5f9;position:relative;direction:ltr;display:inline-block}" +
      (theme === "dark" ? ".wl{--bg:#0f172a;--fg:#f8fafc;--muted:#94a3b8;--line:#334155;--hover:#1e293b}" : "") +
      (theme === "auto" ? "@media (prefers-color-scheme:dark){.wl{--bg:#0f172a;--fg:#f8fafc;--muted:#94a3b8;--line:#334155;--hover:#1e293b}}" : "") +
      ".btn{display:flex;align-items:center;gap:8px;height:44px;padding:0 14px 0 12px;border-radius:999px;border:1px solid var(--line);background:var(--bg);color:var(--fg);font-size:14px;font-weight:600;cursor:pointer;box-shadow:0 8px 24px rgba(15,23,42,.18);transition:transform .15s ease,box-shadow .15s ease;white-space:nowrap;touch-action:none}" +
      ".btn:hover{transform:translateY(-1px);box-shadow:0 12px 28px rgba(15,23,42,.24)}" +
      ".inline .btn{box-shadow:none;height:38px}.inline .btn:hover{transform:none;box-shadow:none;background:var(--hover)}" +
      ".compact .btn{height:38px;padding:0 10px 0 8px;gap:6px;font-size:13px}.compact .dot{width:22px;height:22px}" +
      ".icon .btn{width:44px;padding:0;justify-content:center}.icon .label,.icon .chev{display:none}" +
      ".btn:focus-visible,.opt:focus-visible{outline:3px solid var(--accent);outline-offset:2px}" +
      ".dot{display:grid;place-items:center;width:26px;height:26px;border-radius:999px;background:var(--accent);color:#fff;flex:none}" +
      ".chev{transition:transform .15s ease;color:var(--muted)}.open .chev{transform:rotate(180deg)}" +
      ".spin{width:14px;height:14px;border:2px solid var(--line);border-top-color:var(--accent);border-radius:50%;animation:s .8s linear infinite;display:none}.busy .spin{display:block}" +
      ".test{font-size:10px;font-weight:800;letter-spacing:.04em;padding:2px 6px;border-radius:999px;background:#f59e0b;color:#111}" +
      "@keyframes s{to{transform:rotate(360deg)}}" +
      ".menu{position:absolute;left:0;top:calc(100% + 8px);" +
      "min-width:230px;max-width:calc(100vw - 32px);max-height:min(60vh,420px);overflow:auto;padding:6px;border-radius:14px;border:1px solid var(--line);background:var(--bg);color:var(--fg);box-shadow:0 18px 40px rgba(15,23,42,.25);opacity:0;transform:translateY(-6px);pointer-events:none;transition:opacity .15s ease,transform .15s ease;z-index:1}" +
      ".up .menu{top:auto;bottom:calc(100% + 8px);transform:translateY(6px)}" +
      ".alignr .menu{left:auto;right:0}" +
      ".open .menu{opacity:1;transform:none;pointer-events:auto}" +
      ".opt{display:flex;align-items:center;gap:10px;width:100%;padding:9px 10px;border:0;border-radius:10px;background:transparent;color:inherit;text-align:start;cursor:pointer;font-size:14px}" +
      ".opt:hover,.opt.active{background:var(--hover)}" +
      ".code{min-width:30px;padding:2px 6px;border-radius:6px;background:var(--hover);color:var(--muted);font-size:11px;font-weight:700;text-transform:uppercase;text-align:center}" +
      ".names{display:flex;flex-direction:column;flex:1;min-width:0}.native{font-weight:600}.en{font-size:12px;color:var(--muted)}" +
      ".fl{width:22px;height:16px;border-radius:3px;object-fit:cover;box-shadow:0 0 0 1px rgba(15,23,42,.12);flex:none;display:block}" +
      ".label{display:flex;align-items:center;gap:7px}" +
      ".check{color:var(--accent);visibility:hidden}.opt[aria-selected=true] .check{visibility:visible}" +
      ".err{display:none;padding:8px 10px;font-size:12px;color:#b91c1c}.err.show{display:block}" +
      "@media (max-width:480px){.pill .btn .label{display:none}.pill .btn{padding:0 10px}}" +
      "@media (prefers-reduced-motion:reduce){*{transition:none!important;animation:none!important}}";

    var wrap = document.createElement("div");
    wrap.className = "wl " + style + (settings.mode === "inline" ? " inline" : "");
    wrap.innerHTML =
      '<style>' + css + '</style>' +
      '<button class="btn" type="button" aria-haspopup="listbox" aria-expanded="false" aria-controls="wl-list">' +
      '<span class="dot" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg></span>' +
      '<span class="label"></span>' + (testMode ? '<span class="test" title="Console test: only you can see this">TEST</span>' : '') +
      '<span class="spin" aria-hidden="true"></span>' +
      '<svg class="chev" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>' +
      '</button>' +
      '<div class="menu" id="wl-list" role="listbox" tabindex="-1" aria-label="Choose language"></div>';
    shadow.appendChild(wrap);
    var button = wrap.querySelector(".btn");
    var label = wrap.querySelector(".label");
    var menu = wrap.querySelector(".menu");
    var err = document.createElement("div");
    err.className = "err";
    err.setAttribute("role", "status");
    var options = [];
    var active = 0;

    languages.forEach(function (l, idx) {
      var o = document.createElement("button");
      o.type = "button";
      o.className = "opt";
      o.id = "wl-opt-" + l.code;
      o.setAttribute("role", "option");
      o.setAttribute("aria-selected", "false");
      o.setAttribute("tabindex", "-1");
      o.setAttribute("lang", l.code);
      var flag = flagNode(l.code);
      var code = document.createElement("span"); code.className = "code"; code.textContent = l.code;
      var names = document.createElement("span"); names.className = "names";
      var nat = document.createElement("span"); nat.className = "native"; nat.textContent = l.nativeName || l.name;
      nat.dir = l.rtl ? "rtl" : "ltr";
      var en = document.createElement("span"); en.className = "en"; en.textContent = l.name;
      names.appendChild(nat); if (l.nativeName && l.nativeName !== l.name) names.appendChild(en);
      var check = document.createElement("span"); check.className = "check"; check.textContent = "✓";
      o.appendChild(flag); o.appendChild(names); o.appendChild(check);
      o.addEventListener("click", function () { choose(idx); });
      menu.appendChild(o);
      options.push({ el: o, lang: l });
    });
    menu.appendChild(err);

    function isOpen() { return wrap.classList.contains("open"); }
    function focusOption(i) {
      active = (i + options.length) % options.length;
      options.forEach(function (o, j) { o.el.classList.toggle("active", j === active); });
      menu.setAttribute("aria-activedescendant", options[active].el.id);
      options[active].el.focus({ preventScroll: true });
    }
    /** Opens the menu on the side of the button that has the most room. */
    function orient() {
      var r = button.getBoundingClientRect();
      if (useTrigger) {
        host.style.left = Math.round(r.left) + "px";
        host.style.top = Math.round(r.top) + "px";
        wrap.style.width = r.width + "px";
        wrap.style.height = r.height + "px";
      }
      var need = Math.min(420, window.innerHeight * 0.6) + 12;
      var below = window.innerHeight - r.bottom, above = r.top;
      wrap.classList.toggle("up", below < need && above > below);
      wrap.classList.toggle("alignr", r.left + r.width / 2 > window.innerWidth / 2);
    }
    function open() {
      if (!isOpen()) log("Language menu opened (" + options.length + " languages).");
      orient();
      wrap.classList.add("open");
      button.setAttribute("aria-expanded", "true");
      var sel = 0;
      options.forEach(function (o, j) { if (o.el.getAttribute("aria-selected") === "true") sel = j; });
      focusOption(sel);
    }
    function close(refocus) {
      if (isOpen()) log("Language menu closed.");
      wrap.classList.remove("open");
      button.setAttribute("aria-expanded", "false");
      if (refocus) button.focus({ preventScroll: true });
    }
    function choose(i) {
      log("Visitor chose " + options[i].lang.name + " (" + options[i].lang.code + ").");
      prepareInstant(options[i].lang.code);
      close(true);
      setLanguage(options[i].lang.code, "chosen by the visitor");
    }

    button.addEventListener("click", function () {
      if (button.__wlSuppressClick) { button.__wlSuppressClick = false; return; }
      if (isOpen()) close(false); else open();
    });
    button.addEventListener("keydown", function (e) {
      if (e.key === "ArrowDown" || e.key === "ArrowUp") { e.preventDefault(); open(); }
    });
    menu.addEventListener("keydown", function (e) {
      if (e.key === "ArrowDown") { e.preventDefault(); focusOption(active + 1); }
      else if (e.key === "ArrowUp") { e.preventDefault(); focusOption(active - 1); }
      else if (e.key === "Home") { e.preventDefault(); focusOption(0); }
      else if (e.key === "End") { e.preventDefault(); focusOption(options.length - 1); }
      else if (e.key === "Escape") { e.preventDefault(); close(true); }
      else if (e.key === "Tab") { close(false); }
      else if (e.key === "Enter" || e.key === " ") { e.preventDefault(); choose(active); }
    });
    document.addEventListener("click", function (e) {
      if (removed) return;
      if (useTrigger && e.target.closest) {
        var trigger = e.target.closest(designMode ? "[data-weblingo-preview],[data-weblingo-trigger],button" : "[data-weblingo-trigger],button");
        if (trigger && externalRoots().indexOf(trigger) !== -1) {
          e.preventDefault();
          e.stopImmediatePropagation();
          if (isOpen() && button === trigger) return close(true);
          if (isOpen()) close(false);
          button = trigger;
          button.setAttribute("aria-haspopup", "listbox");
          open();
          return;
        }
      }
      if (isOpen() && e.composedPath().indexOf(host) === -1) close(false);
    }, true);

    ui.setCurrent = function (code) {
      var found = null;
      options.forEach(function (o) {
        var sel = o.lang.code === code;
        o.el.setAttribute("aria-selected", sel ? "true" : "false");
        if (sel) found = o.lang;
      });
      if (useTrigger) return;
      while (label.firstChild) label.removeChild(label.firstChild);
      label.appendChild(flagNode(code));
      label.appendChild(document.createTextNode(style === "compact" ? String(code).toUpperCase() : found ? (found.nativeName || found.name) : String(code).toUpperCase()));
      button.setAttribute("aria-label", "Language: " + (found ? found.name : code) + ". Change language");
    };
    ui.setBusy = function (busy) { wrap.classList.toggle("busy", !!busy); button.setAttribute("aria-busy", busy ? "true" : "false"); };
    ui.setError = function (msg) { err.textContent = msg; err.classList.toggle("show", !!msg); if (msg) open(); };

    if (useTrigger) {
      button.remove();
      button = externalRoots()[0];
      host.style.cssText = "position:fixed;z-index:2147483647;pointer-events:none;line-height:0";
      menu.style.lineHeight = "normal";
      document.body.appendChild(host);
      function reposition() {
        if (!removed && isOpen()) orient();
      }
      window.addEventListener("resize", reposition);
      window.addEventListener("scroll", reposition, true);
      ui.detach = function () {
        close(false);
        window.removeEventListener("resize", reposition);
        window.removeEventListener("scroll", reposition, true);
      };
      return onReady();
    }
    if (designMode) enableDragging(button);
    mount(onReady);
  }

  // ---------------------------------------------------------------------------
  // Boot
  // ---------------------------------------------------------------------------
  function loadConfig() {
    if (preset) {
      if (!preset.config) return Promise.reject(new Error("The script has no embedded configuration"));
      return Promise.resolve(preset.config);
    }
    return getJSON(apiBase + "/api/widget/p/" + encodeURIComponent(projectKey) + "/config");
  }

  function start() {
    var t0 = performance.now();
    if (testMode && window.console) {
      console.info("%cWebLingo TEST%c Console test running. Only this browser tab is affected; reload the page to undo. Nothing is installed on the website.",
        "color:#111;background:#f59e0b;border-radius:3px;padding:2px 6px;font-weight:700", "");
    }
    log("Widget started.", { project: projectKey.slice(0, 10) + "…", api: apiBase || "(embedded data)", page: location.href });
    loadConfig()
      .then(function (cfg) {
        config = cfg;
        if (!matchesPathScope(location)) {
          log("This page is outside the project's path.");
          return;
        }
        settings = resolveSettings(cfg.widget || null);
        accent = settings.accent;
        theme = settings.theme;
        defaultLanguage = settings.defaultLanguage;
        var langs = cfg.languages || [];
        log(
          "Project \"" + cfg.project + "\" loaded in " + since(t0) + ". Languages with approved translations: " +
            langs.filter(function (l) { return l.code !== cfg.sourceLanguage; }).map(function (l) { return l.name + " (" + l.count + ")"; }).join(", ") +
            (langs.length < 2 ? "none" : "") + "."
        );
        if (langFilter) {
          var wanted = langFilter.split(",").map(function (s) { return s.trim().toLowerCase(); });
          langs = langs.filter(function (l) { return l.code === cfg.sourceLanguage || wanted.indexOf(l.code) !== -1; });
        }
        if (langs.length < 2) {
          log("No approved translations" + (langFilter ? " for data-languages=\"" + langFilter + "\"" : "") + " yet, so the language button is hidden.");
          return;
        }
        var connect = settings.mode === "external" ? connectExternal : buildUI;
        if (testMode && !(cfg.widget && cfg.widget.onDeviceOnly)) enableSoftNavigation();
        connect(langs, function () {
          ui.setCurrent(cfg.sourceLanguage);
          if (observeChanges && window.MutationObserver && !designMode) {
            observer = new MutationObserver(onMutations);
            paused(function () {});
            log("Watching the page for content added later (menus, pop-ups, loaded sections).");
          }
          var saved = null;
          if (!testMode && !designMode) { try { saved = localStorage.getItem(STORAGE_KEY); } catch (e) { saved = null; } }
          var initial = saved || defaultLanguage;
          if (initial && initial !== cfg.sourceLanguage && langs.some(function (l) { return l.code === initial; })) {
            setLanguage(initial, saved ? "remembered from the visitor's last choice" : "default language");
          } else {
            log("Showing the original language. Waiting for the visitor to choose.");
          }
        });
      })
      .catch(function (err) {
        logError("Widget disabled: " + (err && err.message ? err.message : err) +
          ". Check the project key and that this site's domain is authorized in the WebLingo tool.");
      });
  }

  /** Removes the widget and restores the original page (used by the console test). */
  function destroy() {
    removed = true;
    if (ui.detach) ui.detach();
    if (observer) observer.disconnect();
    observer = null;
    switchToken++;
    restoreAll();
    currentDict = null;
    currentLang = null;
    if (host && host.parentNode) host.parentNode.removeChild(host);
    host = null;
    window.__weblingoLoaded = false;
    log("Widget removed and the original page restored.");
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
  else start();

  window.WebLingo = {
    setLanguage: setLanguage,
    getLanguage: function () { return currentLang || (config && config.sourceLanguage); },
    getSettings: function () { return settings; },
    remove: destroy,
    _segments: function () { return collectSegments(document.body).map(function (s) { return s.skeleton; }); },
    _hash: sha256
  };
})();
