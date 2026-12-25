/* WebLingo Translator: tool interface (no build step, no dependencies). */
(function () {
  "use strict";

  var T = window.WEBLINGO_TOOL;
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var POPULAR = ["es", "ar", "ur", "fr", "de", "zh", "hi", "pt", "ru", "tr"];
  var STEPS = ["site", "languages", "translate", "button", "install", "review"];

  var state = {
    sites: [],
    site: null,          // summary of the open website (null = new)
    draft: { url: "", name: "", domains: "", maxPages: 15 },
    selected: [],        // chosen language codes
    catalog: T.languages.slice(),
    settings: null,
    running: false,
    stop: false,
    previewReady: false
  };

  // ---------------------------------------------------------------------------
  // Helpers
  // ---------------------------------------------------------------------------
  function api(method, path, body) {
    var opts = { method: method, headers: { "Accept": "application/json", "X-CSRF-Token": T.csrf }, credentials: "same-origin" };
    if (body !== undefined) { opts.headers["Content-Type"] = "application/json"; opts.body = JSON.stringify(body); }
    return fetch(T.base + path, opts).then(function (res) {
      return res.text().then(function (text) {
        var data = {};
        try { data = text ? JSON.parse(text) : {}; } catch (e) { data = { error: "Unexpected server response (HTTP " + res.status + ")." }; }
        if (!res.ok || data.ok === false && data.error) {
          var err = new Error(data.error || ("HTTP " + res.status));
          err.status = res.status;
          err.engine = !!data.engine;
          throw err;
        }
        return data;
      });
    });
  }

  var toastTimer = null;
  function toast(message, bad) {
    var el = $("#toast");
    el.textContent = message;
    el.className = "toast show" + (bad ? " bad" : "");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.className = "toast"; }, bad ? 5000 : 2600);
  }

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  // Flag pictures (emoji flags do not render on Windows).
  var flagUrls = {};
  function rememberFlags(list) { (list || []).forEach(function (l) { if (l.flag) flagUrls[l.code] = l.flag; }); }
  rememberFlags(T.languages);
  function flag(code) {
    var url = flagUrls[code] || (code === "en" ? T.base + "/assets/flags/gb.svg" : T.base + "/assets/flags/xx.svg");
    return '<img class="flag-img" src="' + esc(url) + '" alt="" aria-hidden="true">';
  }

  function langInfo(code) {
    for (var i = 0; i < state.catalog.length; i++) if (state.catalog[i].code === code) return state.catalog[i];
    return { code: code, name: code.toUpperCase(), nativeName: code.toUpperCase(), rtl: false };
  }

  function copyFallback(text) {
    var ta = document.createElement("textarea");
    ta.value = text;
    ta.setAttribute("readonly", "");
    ta.style.position = "fixed"; ta.style.top = "0"; ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try { ok = document.execCommand("copy"); } catch (e) { ok = false; }
    ta.parentNode.removeChild(ta);
    return ok;
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text).catch(function () {
        if (!copyFallback(text)) throw new Error("copy failed");
      });
    }
    return copyFallback(text) ? Promise.resolve() : Promise.reject(new Error("copy failed"));
  }

  // Stored texts are HTML-escaped (&amp; &lt; &gt;) with <gN> markers for links/bold.
  function decodeText(t) {
    return String(t || "").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&amp;/g, "&");
  }
  function encodeText(t) {
    return String(t || "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/&lt;(\/?g\d+)&gt;/g, "<$1>");
  }

  function log(line) {
    var pre = $("#log");
    var time = new Date().toLocaleTimeString();
    pre.textContent += "[" + time + "] " + line + "\n";
    pre.scrollTop = pre.scrollHeight;
  }

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  function normalizeUrl(url) {
    url = (url || "").trim();
    if (url && !/^https?:\/\//i.test(url)) url = "https://" + url;
    try { var u = new URL(url); return u.hostname ? u.href : ""; } catch (e) { return ""; }
  }

  // ---------------------------------------------------------------------------
  // Steps
  // ---------------------------------------------------------------------------
  var currentStep = "site";
  function go(step) {
    if (currentStep === "button" && step !== "button" && saveTimer) {
      clearTimeout(saveTimer);
      saveSettings();
    }
    if (!state.site && STEPS.indexOf(step) > 1) { toast("Save the website and languages first."); step = state.draft.url ? "languages" : "site"; }
    currentStep = step;
    hideHome();
    // Review is optional: its step only shows while it is open.
    $('#steps [data-step="review"]').hidden = step !== "review";
    $$("[data-panel]").forEach(function (p) { p.hidden = p.getAttribute("data-panel") !== step; });
    $$("#steps button").forEach(function (b) {
      var s = b.getAttribute("data-step");
      if (s === step) b.setAttribute("aria-current", "step"); else b.removeAttribute("aria-current");
      b.disabled = !state.site && STEPS.indexOf(s) > 1;
      b.classList.toggle("done", !!state.site && (s === "site" || s === "languages" || (s === "translate" && coverage(state.site) === 100)));
    });
    if (step === "button") { renderSettings(); loadPreview(); renderPreview(); }
    if (step === "install") loadScripts();
    if (step === "review") { loadReview(); loadImages(); }
    if (step === "translate") { renderTranslateSummary(); loadPortalStatus(); }
    window.scrollTo({ top: 0, behavior: "smooth" });
  }
  $$("#steps button").forEach(function (b) { b.addEventListener("click", function () { go(b.getAttribute("data-step")); }); });
  $$("[data-goto]").forEach(function (b) { b.addEventListener("click", function () { go(b.getAttribute("data-goto")); }); });

  // ---------------------------------------------------------------------------
  // Websites list
  // ---------------------------------------------------------------------------
  function loadSites() {
    return api("GET", "/api/sites").then(function (data) {
      state.sites = data.sites || [];
      if (state.site) {
        var saved = state.sites.find(function (s) { return s.id === state.site.id; });
        if (saved) { state.site.languages = saved.languages; state.site.strings = saved.strings; }
      }
      renderSiteList();
    }).catch(function (e) { toast(e.message, true); });
  }

  function coverage(site) {
    var total = site.strings * site.languages.length;
    var approved = site.languages.reduce(function (n, l) { return n + Math.min(site.strings, l.approved); }, 0);
    return total ? Math.floor(100 * approved / total) : 0;
  }
  // ---- Home: saved websites as cards ----
  var homeVisible = false;
  function showHome() {
    if (currentStep === "button" && saveTimer) { clearTimeout(saveTimer); saveSettings(); }
    homeVisible = true;
    $("#homeView").hidden = false;
    $("#workspace").hidden = true;
    $("#toggleSites").setAttribute("aria-current", "page");
    renderSiteList();
    window.scrollTo({ top: 0, behavior: "smooth" });
  }
  function hideHome() {
    homeVisible = false;
    $("#homeView").hidden = true;
    $("#workspace").hidden = false;
    $("#toggleSites").removeAttribute("aria-current");
  }
  $("#toggleSites").addEventListener("click", function () {
    if (homeVisible && state.site) { go(currentStep); return; }
    showHome();
  });
  $("#homeNew").addEventListener("click", function () { $("#newSite").click(); });

  /** One status for a website card: running, done, translated, partly translated or not started. */
  function siteStatus(s) {
    var pct = coverage(s);
    var running = state.running && state.site && state.site.id === s.id;
    var portal = s.settings && s.settings.onDeviceOnly;
    if (running) return { cls: "running", label: "Translating…", pct: pct };
    if (portal && !s.strings) return { cls: "portal", label: "Portal · on-device", pct: 0 };
    if (pct === 100 && s.settings && s.settings.completed) return { cls: "complete", label: "Done", pct: pct };
    if (pct === 100) return { cls: "complete", label: "Translated", pct: pct };
    if (!s.strings) return { cls: "new", label: "Not translated yet", pct: 0 };
    return { cls: "partial", label: pct + "% translated", pct: pct };
  }

  function ring(pct, cls) {
    var r = 22, c = 2 * Math.PI * r, off = c * (1 - pct / 100);
    var inner = cls === "complete"
      ? '<path d="M17 27.5l6 6 12-13" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>'
      : '<text x="26" y="30.5" text-anchor="middle">' + pct + "%</text>";
    return '<svg class="sc-ring ' + cls + '" viewBox="0 0 52 52" width="52" height="52" aria-hidden="true">' +
      '<circle cx="26" cy="26" r="' + r + '" class="track"/>' +
      '<circle cx="26" cy="26" r="' + r + '" class="value" stroke-dasharray="' + c.toFixed(2) + '" stroke-dashoffset="' + off.toFixed(2) + '"/>' + inner + "</svg>";
  }

  function renderSiteList() {
    var total = state.sites.length;
    var translated = state.sites.filter(function (s) { return coverage(s) === 100; }).length;
    $("#toggleSitesLabel").textContent = "Home" + (total ? " (" + total + ")" : "");
    $("#homeStats").textContent = !total ? "No websites yet. Start by translating your first website." :
      total + (total === 1 ? " website · " : " websites · ") + translated + " fully translated" +
      (total - translated ? " · " + (total - translated) + " in progress" : "");
    var q = ($("#siteSearch").value || "").toLowerCase();
    var list = $("#siteList");
    var items = state.sites.filter(function (s) { return !q || (s.name + " " + s.url).toLowerCase().indexOf(q) !== -1; });
    if (!items.length) {
      list.innerHTML = '<li class="empty">' + (total ? "No website matches “" + esc(q) + "”." : "Your translated websites appear here as cards.") + "</li>";
      return;
    }
    list.innerHTML = items.map(function (s) {
      var langs = s.languages.map(function (l) { return flag(l.code); }).join("");
      var current = state.site && state.site.id === s.id;
      var st = siteStatus(s);
      var badge = st.cls === "complete" ? '<span class="sc-badge complete">✓ ' + st.label + "</span>" : '<span class="sc-badge ' + st.cls + '">' + st.label + "</span>";
      return '<li><button type="button" class="site-card ' + st.cls + '" data-site="' + s.id + '"' + (current ? ' aria-current="true"' : "") + ">" +
        '<span class="sc-top">' + ring(st.pct, st.cls) + '<span class="sc-title"><span class="s-name">' + esc(s.name) + "</span>" +
        '<span class="s-meta">' + esc(s.url.replace(/^https?:\/\//, "")) + "</span></span></span>" +
        badge +
        '<span class="s-meta">' + langs + " " + s.languages.length + (s.languages.length === 1 ? " language" : " languages") + "</span>" +
        '<span class="s-status"><span>' + s.pages + (s.pages === 1 ? " page · " : " pages · ") + s.strings + (s.strings === 1 ? " text" : " texts") + "</span><strong>" + st.pct + "%</strong></span>" +
        '<progress max="100" value="' + st.pct + '" aria-label="Translated">' + st.pct + "%</progress></button></li>";
    }).join("");
    $$("[data-site]", list).forEach(function (b) {
      b.addEventListener("click", function () { openSite(parseInt(b.getAttribute("data-site"), 10)); });
    });
  }
  $("#siteSearch").addEventListener("input", function () { if (!homeVisible) showHome(); else renderSiteList(); });

  function openSite(id, step) {
    if (state.running || state.saving) { toast("Wait for the current operation to finish."); return Promise.resolve(); }
    if (saveTimer) { clearTimeout(saveTimer); saveSettings(); }
    var request = ++siteRequest;
    return api("GET", "/api/sites/" + id).then(function (data) {
      if (request !== siteRequest) return;
      setSite(data.site);
      renderSiteList();
      go(step || (coverage(data.site) === 100 ? "install" : "translate"));
    }).catch(function (e) { toast(e.message, true); });
  }

  var siteRequest = 0;
  function setSite(site) {
    siteRequest++;
    delete $("#preview").dataset.site;
    state.candidates = null;
    $("#saveState").textContent = "";
    if (saveTimer) { clearTimeout(saveTimer); saveSettings(); }
    state.site = site;
    state.selected = site ? site.languages.map(function (l) { return l.code; }) : [];
    state.settings = site ? Object.assign({}, site.settings) : null;
    state.draft = site ? { url: site.url, name: site.name, domains: (site.domains || []).join(", "), maxPages: state.draft.maxPages } : { url: "", name: "", domains: "", maxPages: state.draft.maxPages };
    $("#siteUrl").value = state.draft.url;
    paintDraftScope();
    $("#siteName").value = site ? site.name : "";
    $("#siteDomains").value = state.draft.domains;
    $("#siteTitle").textContent = site ? site.name : "New website";
    $("#siteSubtitle").textContent = site ? site.url : "Enter a website, choose languages, translate, place the button, test, install.";
    $("#openSite").classList.toggle("hidden", !site);
    $("#deleteSite").classList.toggle("hidden", !site);
    if (site) $("#openSite").href = site.url;
    $("#pageList").innerHTML = '<li class="muted">' + (site && site.pages ? site.pages + " pages scanned earlier. Start again to pick up new or changed text." : "Not scanned yet.") + "</li>";
    $("#pagesCount").textContent = "";
    $("#log").textContent = "";
    renderLanguages();
    renderLangProgressFromSite();
  }

  $("#newSite").addEventListener("click", function () {
    if (state.running || state.saving) { toast("Wait for the current operation to finish."); return; }
    setSite(null);
    renderSiteList();
    go("site");
    $("#siteUrl").focus();
  });

  $("#deleteSite").addEventListener("click", function () {
    if (!state.site || state.running || state.saving) return;
    if (!confirm("Delete “" + state.site.name + "” and all its translations? The script on the website will stop working. This cannot be undone.")) return;
    api("DELETE", "/api/sites/" + state.site.id).then(function () {
      toast("Website deleted.");
      setSite(null);
      loadSites().then(function () { if (state.sites.length) showHome(); else go("site"); });
    }).catch(function (e) { toast(e.message, true); });
  });

  // ---------------------------------------------------------------------------
  // Whole website, or only the given link and its related pages?
  // Asked when the address is a page or folder inside a website.
  // ---------------------------------------------------------------------------
  function scopeOf(url) {
    var u;
    try { u = new URL(url); } catch (e) { return null; }
    var path = u.pathname;
    if (/^\/*(index\.(html?|php|aspx?|jsp))?$/i.test(path)) return null;
    var folder = path.replace(/\/+$/, "");
    if (/\.[a-z0-9]+$/i.test(folder) || /\/(log-?in|sign-?in|authenticate)$/i.test(folder)) folder = folder.slice(0, folder.lastIndexOf("/"));
    return { host: u.host, label: folder ? folder + "/" : path };
  }
  function paintScope(box, url, mode) {
    var s = scopeOf(url);
    $(box).hidden = !s;
    if (!s) return;
    $(box + ' [data-scope="section"]').textContent = "Starts at this link and stays in " + s.host + s.label + ". Behind a login, the portal's other pages are included too. Public pages and the home page are not.";
    $(box + ' [data-scope="site"]').textContent = "Every page of " + s.host + " that the scan finds, up to the page limit.";
    $$(box + " input").forEach(function (r) { r.checked = r.value === mode; });
  }
  function paintDraftScope() {
    var url = normalizeUrl($("#siteUrl").value);
    var saved = state.site && url && normalizeUrl(state.site.url).split("#")[0] === url.split("#")[0] ? state.site : null;
    paintScope("#scopeAsk", url || "", state.draft.scope || (saved && saved.scope ? saved.scope.mode : "section"));
  }
  $("#siteUrl").addEventListener("input", paintDraftScope);
  $$("#scopeAsk input").forEach(function (r) { r.addEventListener("change", function () { state.draft.scope = r.value; }); });
  function saveScope(site, mode) {
    return api("PUT", "/api/sites/" + site.id + "/settings", { scanScope: mode }).then(function () {
      return api("GET", "/api/sites/" + site.id);
    }).then(function (d) {
      if (state.site && state.site.id === site.id) {
        state.site = d.site;
        if (state.settings) state.settings.scanScope = d.site.settings.scanScope;
        state.draft.scope = "";
      }
      return d.site;
    });
  }
  $$("#scopeAsk2 input").forEach(function (r) {
    r.addEventListener("change", function () {
      var site = state.site;
      if (!site || state.running || state.saving) return;
      state.saving = true;
      $("#startTranslate").disabled = true;
      saveScope(site, r.value).then(function () {
        toast(r.value === "site" ? "The whole website will be scanned." : "Only this link and its related pages will be scanned.");
        loadSites();
      }).catch(function (e) { toast(e.message, true); }).then(function () {
        state.saving = false;
        if (state.site && state.site.id === site.id) { paintDraftScope(); renderLangProgressFromSite(); renderTranslateSummary(); }
      });
    });
  });

  // ---------------------------------------------------------------------------
  // Step 1: website
  // ---------------------------------------------------------------------------
  $("#saveSite").addEventListener("click", function () {
    if (state.running || state.saving) return;
    var url = normalizeUrl($("#siteUrl").value);
    if (!url) { toast("Enter a valid website address, e.g. https://example.com", true); $("#siteUrl").focus(); return; }
    var scope = scopeOf(url) ? ($("#scopeAsk input:checked") || { value: "section" }).value : "";
    if (state.site && normalizeUrl(state.site.url).split("#")[0] !== url.split("#")[0]) {
      var newName = $("#siteName").value === state.site.name ? "" : $("#siteName").value;
      setSite(null);
      $("#siteName").value = newName;
      renderSiteList();
      toast("Saving this address separately. Your previous website is unchanged.");
    }
    state.draft.url = url;
    state.draft.scope = scope;
    state.draft.name = $("#siteName").value.trim();
    state.draft.domains = $("#siteDomains").value.trim();
    state.draft.maxPages = Math.max(1, Math.min(T.maxPages, parseInt($("#maxPages").value, 10) || 10));
    $("#siteUrl").value = url;
    paintDraftScope();
    if (!state.site) { go("languages"); return; }
    var body = { url: url, name: state.draft.name };
    if (state.draft.domains) body.domains = state.draft.domains;
    var saved = state.site;
    (scope && !(saved.scope && saved.scope.mode === scope) ? saveScope(saved, scope) : Promise.resolve()).then(function () { return api("PUT", "/api/sites/" + saved.id, body); }).then(function (data) {
      setSite(data.site);
      loadSites();
      go("languages");
    }).catch(function (e) { toast(e.message, true); });
  });

  // ---------------------------------------------------------------------------
  // Step 2: languages
  // ---------------------------------------------------------------------------
  function renderLanguages() {
    var q = ($("#langSearch").value || "").toLowerCase();
    var grid = $("#langGrid");
    grid.innerHTML = state.catalog.filter(function (l) {
      return !q || (l.name + " " + l.nativeName + " " + l.code).toLowerCase().indexOf(q) !== -1;
    }).map(function (l) {
      var on = state.selected.indexOf(l.code) !== -1;
      var unavailable = l.available === false;
      return '<label class="lang-card' + (unavailable ? " unavailable" : "") + '" title="' + (unavailable ? "Not installed on the translation server" : esc(l.name)) + '">' +
        '<input type="checkbox" value="' + esc(l.code) + '"' + (on ? " checked" : "") + (unavailable ? " disabled" : "") + ">" +
        '<span class="flag" aria-hidden="true">' + flag(l.code) + "</span>" +
        '<span class="names"><b>' + esc(l.name) + '</b><span dir="' + (l.rtl ? "rtl" : "ltr") + '">' + esc(l.nativeName) + (l.rtl ? " · RTL" : "") + "</span></span></label>";
    }).join("") || '<p class="muted">No language matches.</p>';
    $$("input", grid).forEach(function (cb) {
      cb.addEventListener("change", function () {
        toggleLang(cb.value, cb.checked);
      });
    });
    $("#popularLangs").innerHTML = POPULAR.filter(function (c) { return state.catalog.some(function (l) { return l.code === c; }); }).map(function (c) {
      var l = langInfo(c);
      return '<button type="button" class="chip' + (state.selected.indexOf(c) !== -1 ? " on" : "") + '" data-lang="' + c + '">' + flag(c) + " " + esc(l.name) + "</button>";
    }).join("");
    $$("#popularLangs .chip").forEach(function (b) {
      b.addEventListener("click", function () {
        var c = b.getAttribute("data-lang");
        toggleLang(c, state.selected.indexOf(c) === -1);
        renderLanguages();
      });
    });
    $("#langCount").textContent = state.selected.length + " selected";
  }

  function toggleLang(code, on) {
    var i = state.selected.indexOf(code);
    if (on && i === -1) state.selected.push(code);
    if (!on && i !== -1) state.selected.splice(i, 1);
    $("#langCount").textContent = state.selected.length + " selected";
    $$("#popularLangs .chip").forEach(function (b) { b.classList.toggle("on", state.selected.indexOf(b.getAttribute("data-lang")) !== -1); });
  }

  $("#langSearch").addEventListener("input", renderLanguages);
  $("#langClear").addEventListener("click", function () { state.selected = []; renderLanguages(); });

  $("#saveLanguages").addEventListener("click", function () {
    if (!state.selected.length) { toast("Choose at least one language.", true); return; }
    if (!state.draft.url) { toast("Enter the website address first.", true); go("site"); return; }
    var btn = $("#saveLanguages");
    btn.disabled = true;
    state.saving = true;
    var request = state.site
      ? api("PUT", "/api/sites/" + state.site.id, { languages: state.selected })
      : api("POST", "/api/sites", { url: state.draft.url, name: state.draft.name, languages: state.selected }).then(function (data) {
        if (!data.created) toast("Reopened the saved website and kept its existing languages.");
        var next = Promise.resolve(data);
        if (state.draft.scope) next = saveScope(data.site, state.draft.scope).then(function (site) { return { site: site }; });
        if (state.draft.domains) next = next.then(function () { return api("PUT", "/api/sites/" + data.site.id, { domains: state.draft.domains + ", " + new URL(state.draft.url).hostname }); });
        return next;
      });
    request.then(function (data) {
      $("#siteSearch").value = "";
      setSite(data.site);
      return loadSites();
    }).then(function () {
      go("translate");
    }).catch(function (e) { toast(e.message, true); }).then(function () { btn.disabled = false; state.saving = false; });
  });

  // ---------------------------------------------------------------------------
  // Step 3: scan + translate
  // ---------------------------------------------------------------------------
  function renderTranslateSummary() {
    if (!state.site) return;
    var langs = state.site.languages.map(function (l) { return flag(l.code) + " " + esc(l.name); }).join(", ");
    var scope = state.site.scope || {};
    var from = !scope.ask ? esc(state.site.url) : scope.mode === "section" ? "<b>" + esc(state.site.url) + " and its related pages only</b>" : "the whole website " + esc(new URL(state.site.url).host);
    $("#translateSummary").innerHTML = "Up to " + state.draft.maxPages + " pages of " + from + " (links on every page and the sitemap are followed) into " + langs + ".";
    paintScope("#scopeAsk2", state.site.url, scope.mode);
    $$("#scopeAsk2 input").forEach(function (r) { r.disabled = state.running; });
    renderDetected();
    var portal = !!state.site.settings.onDeviceOnly;
    $("#onDeviceOnly").checked = portal;
    if (!state.running) $("#startTranslate").disabled = portal;
    renderEta();
    renderDone();
    renderPortalLogin();
  }

  // ---- Pages behind a login: sign in on the server with a test account ----
  var pl = { siteId: null, session: null, busy: false };
  function portalKey(site) { return "weblingo:portal:" + site.id; }
  function loadPortalStatus() {
    var site = state.site;
    if (!site) return;
    if (pl.siteId !== site.id) {
      pl = { siteId: site.id, session: null, busy: false };
      var saved = {};
      try { saved = JSON.parse(localStorage.getItem(portalKey(site)) || "{}"); } catch (e) { saved = {}; }
      $("#plUrl").value = saved.loginUrl || "";
      $("#plUser").value = saved.username || "";
      $("#plPass").value = "";
      $("#plCookie").value = "";
      $("#plStatus").innerHTML = "";
      $("#portalLogin").open = false;
    }
    api("GET", "/api/sites/" + site.id + "/portal-login").then(function (d) {
      if (!state.site || state.site.id !== site.id) return;
      pl.session = d.session;
      if (d.session.active) $("#portalLogin").open = true;
      renderPortalLogin();
    }).catch(function () { /* older server: no portal sign-in */ });
  }
  function renderPortalLogin() {
    var s = pl.session;
    var device = !!(state.site && state.site.settings.onDeviceOnly);
    var active = !!(s && s.active);
    $("#plBadge").textContent = active ? "✓ Signed in" : "";
    $("#plBadge").className = "pl-badge" + (active ? " on" : "");
    $("#plDeviceNote").classList.toggle("hidden", !device);
    ["#plUrl", "#plUser", "#plPass", "#plLogin", "#plCookie", "#plUseCookie"].forEach(function (sel) { $(sel).disabled = device || pl.busy || state.running; });
    $("#plLogout").classList.toggle("hidden", !active);
    $("#plLogout").disabled = pl.busy || state.running;
    $("#plLogin").textContent = active ? "Sign in again" : "Sign in and check";
    // A failed attempt keeps its error on screen (the earlier session stays usable).
    if (active && !pl.busy && !pl.error) {
      var home = s.home || {};
      $("#plStatus").className = "pl-status ok";
      $("#plStatus").innerHTML = "<b>✓ Signed in" + (s.method === "cookie" ? " with the pasted session" : " as " + esc(s.user)) + ".</b> " +
        (home.url ? "The portal page " + esc(home.url) + " opened" + (home.texts ? " with " + home.texts + " texts" : "") + ". " : "") +
        "<b>Start translation</b> now scans and translates the pages behind the login" + (state.site.scope && state.site.scope.mode === "site" ? " and the rest of the website" : "") + ". The preview in step 4 shows the signed-in page too.";
    }
  }
  function portalRequest(body, busyText) {
    var site = state.site;
    if (!site || pl.busy) return;
    pl.busy = true;
    pl.error = false;
    $("#plStatus").className = "pl-status";
    $("#plStatus").textContent = busyText;
    renderPortalLogin();
    api("POST", "/api/sites/" + site.id + "/portal-login", body).then(function (d) {
      if (!state.site || state.site.id !== site.id) return;
      pl.session = d.session;
      $("#plPass").value = "";
      $("#plCookie").value = "";
      delete $("#preview").dataset.site; // reload the preview with (or without) the session
      if (!d.session.active) { $("#plStatus").textContent = "Session forgotten. Scans now see only public pages."; $("#plStatus").className = "pl-status"; }
      toast(d.session.active ? "Signed in to the portal ✓" : "Portal session forgotten.");
    }).catch(function (e) {
      pl.error = true;
      $("#plStatus").className = "pl-status bad";
      $("#plStatus").textContent = e.message + (pl.session && pl.session.active ? " The earlier sign-in is still active." : "");
    }).then(function () {
      pl.busy = false;
      renderPortalLogin();
    });
  }
  $("#plLogin").addEventListener("click", function () {
    if (!state.site) return;
    var body = { action: "login", loginUrl: $("#plUrl").value.trim(), username: $("#plUser").value.trim(), password: $("#plPass").value };
    if (!body.username || !body.password) { toast("Enter the test email (or username) and password.", true); return; }
    try { localStorage.setItem(portalKey(state.site), JSON.stringify({ loginUrl: body.loginUrl, username: body.username })); } catch (e) { /* ignore */ }
    portalRequest(body, "Signing in to the portal with the test account…");
  });
  $("#plPass").addEventListener("keydown", function (e) { if (e.key === "Enter") $("#plLogin").click(); });
  $("#plLogout").addEventListener("click", function () { portalRequest({ action: "logout" }, "Forgetting the session…"); });
  $("#plUseCookie").addEventListener("click", function () {
    var cookie = $("#plCookie").value.trim();
    if (!cookie) { toast("Paste the cookie value first.", true); return; }
    portalRequest({ action: "cookie", cookie: cookie }, "Checking the pasted session…");
  });

  // ---- Time estimate before a run, and the "translated" card after it ----
  // Speeds measured on this computer are remembered for the next estimate.
  function rate(name, fallback) {
    try { var v = parseFloat(localStorage.getItem("weblingo:" + name)); return v > 0 && v < 60 ? v : fallback; } catch (e) { return fallback; }
  }
  function rememberRate(name, value) {
    if (!(value > 0) || !isFinite(value)) return;
    try { localStorage.setItem("weblingo:" + name, String(Math.round(value * 1000) / 1000)); } catch (e) { /* storage blocked */ }
  }
  function estimateRun(site) {
    var langs = site.languages.length || 1;
    var pages = Math.max(site.pages || 0, state.draft.maxPages);
    var known = site.strings > 0;
    var scan = pages * rate("secPerPage", 1.6) + 5;
    var perText = rate("secPerText", 0.35);
    if (!known) {
      // Not scanned yet: menus and footers repeat, so a page usually adds
      // 10–40 new texts. Show a range; it becomes exact after the scan.
      return { known: false, pages: pages, langs: langs, low: scan + pages * 10 * langs * perText, high: scan + pages * 40 * langs * perText };
    }
    var pending = site.languages.reduce(function (n, l) { return n + Math.max(0, site.strings - l.approved); }, 0);
    return { seconds: scan + pending * perText, pending: pending, pages: pages, langs: langs, known: true };
  }
  function renderEta() {
    var box = $("#etaBox");
    var site = state.site;
    if (!site || state.running || site.settings.onDeviceOnly) { box.hidden = true; return; }
    var e = estimateRun(site);
    box.hidden = false;
    if (e.known && !e.pending) {
      $("#etaTitle").textContent = "Estimated time: about " + duration(state.draft.maxPages * rate("secPerPage", 1.6) + 5) + " to re-check the pages";
      $("#etaText").textContent = "Everything scanned earlier is already translated. A new run only picks up new or changed text.";
      return;
    }
    $("#etaTitle").textContent = "Estimated time: " + (e.known ? "about " + duration(e.seconds) : "between " + duration(e.low) + " and " + duration(e.high));
    $("#etaText").textContent = (e.known ? e.pending.toLocaleString() + " translations to make" : "Up to " + e.pages + " pages") +
      " into " + e.langs + (e.langs === 1 ? " language" : " languages") + ". " +
      (e.known ? "" : "The estimate becomes exact after the first scan. ") +
      "You don't have to wait here: keep this tab open and do other work.";
  }
  function renderDone() {
    var site = state.site;
    var card = $("#translateDone");
    if (!site || state.running || !site.strings) { card.hidden = true; return; }
    var pct = coverage(site);
    card.hidden = pct < 100;
    if (pct < 100) return;
    $("#doneTitle").textContent = site.settings && site.settings.completed ? "Translated and marked as done" : "This website is translated";
    $("#doneText").textContent = "100% of " + site.strings.toLocaleString() + " texts on " + site.pages + (site.pages === 1 ? " page" : " pages") +
      " are translated into " + site.languages.map(function (l) { return l.name; }).join(", ") + "." +
      (state.lastRun && state.lastRun.siteId === site.id ? " Finished in " + duration(state.lastRun.seconds) + "." : "") +
      " Place the language button next, or mark the website as done.";
  }

  var baseTitle = document.title;
  function setTabTitle(prefix) { document.title = prefix ? prefix + " · " + baseTitle : baseTitle; }
  document.addEventListener("visibilitychange", function () {
    if (!document.hidden && !state.running && document.title !== baseTitle) setTimeout(function () { if (!state.running) setTabTitle(""); }, 5000);
  });

  function notifyDone(site, ok) {
    if (!("Notification" in window) || Notification.permission !== "granted" || !document.hidden) return;
    try {
      new Notification(ok ? "Website translated ✓" : "Translation run stopped", {
        body: site.name + (ok ? " is translated. Open WebLingo to place the button." : ". Open WebLingo to see the details.")
      });
    } catch (e) { /* not allowed here */ }
  }

  // "Mark as done": saved with the website, then back to the home cards.
  $$("[data-mark-done]").forEach(function (b) {
    b.addEventListener("click", function () {
      if (!state.site || state.running) return;
      var site = state.site;
      if (saveTimer) { clearTimeout(saveTimer); saveSettings(); }
      b.disabled = true;
      api("PUT", "/api/sites/" + site.id + "/settings", { completed: true }).then(function (data) {
        site.settings = data.settings;
        if (state.settings) state.settings.completed = true;
        toast("✓ " + site.name + " is marked as done.");
        return loadSites();
      }).then(function () {
        showHome();
      }).catch(function (e) { toast(e.message, true); }).then(function () { b.disabled = false; });
    });
  });

  $("#onDeviceOnly").addEventListener("change", function () {
    if (!state.site || state.running) return;
    var site = state.site;
    var enabled = this.checked;
    state.saving = true;
    this.disabled = true;
    $("#startTranslate").disabled = true;
    api("PUT", "/api/sites/" + site.id + "/settings", {onDeviceOnly: enabled}).then(function (data) {
      if (state.site !== site) return;
      site.settings = data.settings;
      state.settings = Object.assign({}, data.settings);
      resetConsoleCache();
      toast(enabled ? "Portal mode saved. Open Test & install." : "Public scan enabled.");
      if (currentStep === "install") loadScripts();
    }).catch(function (e) {
      toast(e.message, true);
    }).then(function () {
      state.saving = false;
      $("#onDeviceOnly").disabled = false;
      renderTranslateSummary();
    });
  });

  // A language switcher the website already has (found while scanning).
  function renderDetected() {
    var list = state.site && state.site.detected && state.site.detected.switchers || [];
    var external = (state.settings || (state.site && state.site.settings) || {}).mode === "external";
    ["#switcherWarning", "#switcherWarning2"].forEach(function (sel) {
      var el = $(sel);
      if (!list.length || external) { el.classList.add("hidden"); return; }
      el.classList.remove("hidden");
      el.innerHTML = "<strong>Existing language control detected</strong><p>Use the template menu to avoid a duplicate button.</p>" +
        list.map(function (w) { return '<p>' + esc(w.name) + ' <code>' + esc(w.selector) +
          '</code> <button type="button" class="btn btn-sm btn-ghost" data-use="' + esc(w.selector) + '">Use this selector</button></p>'; }).join("");
      $$("[data-use]", el).forEach(function (b) {
        b.addEventListener("click", function () {
          go("button");
          setRadio("mode", "external");
          $("#externalSelector").value = b.getAttribute("data-use");
          settingsChanged();
          $("#externalSelector").focus();
        });
      });
    });
    $("#detectedChips").innerHTML = list.map(function (w) {
      return '<button type="button" class="chip" data-ext="' + esc(w.selector) + '">' + esc(w.name) + ": " + esc(w.selector) + "</button>";
    }).join("");
    $$("#detectedChips .chip").forEach(function (b) {
      b.addEventListener("click", function () { $("#externalSelector").value = b.getAttribute("data-ext"); settingsChanged(); });
    });
  }

  function renderLangProgressFromSite() {
    var box = $("#langProgress");
    if (!state.site) { box.innerHTML = ""; return; }
    box.innerHTML = state.site.languages.map(function (l) {
      return langRow(l.code, l.approved, state.site.strings, l.percent >= 100 ? "done" : "");
    }).join("");
  }

  function langRow(code, done, total, cls) {
    var l = langInfo(code);
    var pct = total > 0 ? Math.min(100, Math.floor((done / total) * 100)) : 0;
    return '<div class="lp ' + (cls || "") + '" data-lp="' + esc(code) + '"><span>' + flag(code) + " " + esc(l.name) + '</span>' +
      '<span class="bar"><i style="width:' + pct + '%"></i></span><span class="num">' + done + " / " + total + " · " + pct + "%</span></div>";
  }

  function updateLangRow(code, done, total, cls, note) {
    var row = $('[data-lp="' + code + '"]');
    if (!row) { $("#langProgress").insertAdjacentHTML("beforeend", langRow(code, done, total, cls)); return; }
    var pct = total > 0 ? Math.min(100, Math.floor((done / total) * 100)) : 100;
    row.className = "lp " + (cls || "");
    $(".bar i", row).style.width = pct + "%";
    $(".num", row).textContent = note || (done + " / " + total + " · " + pct + "%");
  }

  function pageItem(url, status, text) {
    var icons = { wait: ["", "○"], run: ["run", "◌"], ok: ["ok", "✓"], bad: ["bad", "✕"] };
    var ic = icons[status] || icons.wait;
    return '<span class="ic ' + ic[0] + '">' + ic[1] + '</span><span class="u" title="' + esc(url) + '">' + esc(url.replace(/^https?:\/\/[^/]+/, "") || "/") + '</span><span class="n">' + esc(text || "") + "</span>";
  }

  $("#startTranslate").addEventListener("click", runTranslation);
  $("#stopTranslate").addEventListener("click", function () { state.stop = true; log("Stopping after the current request…"); });

  var translationClock = null;
  function duration(seconds) {
    seconds = Math.ceil(seconds);
    var hours = Math.floor(seconds / 3600);
    var minutes = Math.floor(seconds / 60) % 60;
    return (hours ? hours + "h " : "") + (hours || minutes ? minutes + "m " : "") + seconds % 60 + "s";
  }
  function paintTranslationClock() {
    var clock = translationClock;
    $("#translationElapsed").textContent = duration((performance.now() - clock.started) / 1000) + " elapsed";
    // One bar for the whole run: scanning fills the first 20%, translating
    // the rest. It never moves backwards (more pages can be found mid-scan).
    var raw = clock.total ? 20 + 80 * clock.processed / clock.total
      : clock.scanFinished ? 20 : clock.scanTotal ? 20 * clock.scanDone / clock.scanTotal : 0;
    if (clock.finished) raw = 100;
    clock.maxPct = Math.max(clock.maxPct || 0, Math.min(100, Math.floor(raw)));
    var pct = clock.maxPct;
    $("#overallBar").style.width = pct + "%";
    $("#overallPct").textContent = pct + "%";
    if (state.running) setTabTitle("(" + pct + "%) " + (clock.total ? "Translating" : "Scanning"));
    if (!clock.total && clock.scanTotal && clock.scanDone && !clock.scanFinished) {
      var perPage = (performance.now() - clock.started) / 1000 / clock.scanDone;
      $("#translationEstimate").textContent = "Pages: " + clock.scanDone + " of " + clock.scanTotal + " · about " + duration(perPage * Math.max(0, clock.scanTotal - clock.scanDone)) + " of scanning left";
    }
    if (!clock.total || !clock.processed) return;
    var remaining = clock.total - clock.processed;
    var secondsPerItem = clock.measuredSeconds / clock.processed;
    var estimate = remaining * secondsPerItem - (performance.now() - clock.lastProgress) / 1000;
    $("#translationEstimate").textContent = !remaining ? "Finishing…" :
      estimate > 0 ? "About " + duration(estimate) + " left" : "Taking longer than estimated…";
  }
  function recordTranslationProgress(job, processed, finished) {
    var clock = translationClock;
    var previous = clock.jobs.get(job.id) || 0;
    var count = finished ? job.total : Math.min(job.total, processed);
    if (count <= previous) return;
    var now = performance.now();
    // Time from the previous completed batch includes downloads and retries.
    clock.measuredSeconds += (now - clock.lastProgress) / 1000;
    clock.lastProgress = now;
    clock.jobs.set(job.id, count);
    clock.processed += count - previous;
    paintTranslationClock();
  }

  function setRunning(on) {
    state.running = on;
    renderSiteList();
    $("#startTranslate").disabled = on;
    $("#startTranslate").textContent = on ? "Working…" : "Start translation";
    $("#stopTranslate").classList.toggle("hidden", !on);
    $("#newSite").disabled = on;
    $("#onDeviceOnly").disabled = on;
    renderPortalLogin();
  }

  function pageKey(u) { return String(u).replace(/#.*$/, "").replace(/\/+$/, "").toLowerCase(); }

  function runTranslation() {
    if (!state.site || state.running) return;
    if (state.saving) { toast("Still saving the website. Try again in a moment."); return; }
    var site = state.site;
    if (site.settings.onDeviceOnly) { go("install"); return; }
    if (site.scope && site.scope.ask && !site.scope.chosen) {
      // Project from before this question: keep the answer shown on the screen.
      state.saving = true;
      saveScope(site, ($("#scopeAsk2 input:checked") || { value: site.scope.mode }).value).then(function () {
        state.saving = false;
        if (state.site && state.site.id === site.id) runTranslation();
      }).catch(function (e) { state.saving = false; toast(e.message, true); });
      return;
    }
    delete $("#preview").dataset.site;
    state.stop = false;
    var finished = false;
    // Chrome's translator must be created during the click (it may download a
    // language model, which browsers only allow right after a user action).
    var useChrome = $("#engineChoice").value === "chrome" && !!chromeApi();
    var chromeTranslators = useChrome ? prepareChrome(site.languages) : null;
    var readImgs = $("#readImages").checked;
    if ("Notification" in window && Notification.permission === "default") {
      try { Notification.requestPermission(); } catch (e) { /* ignore */ }
    }
    $("#notifyHint").hidden = !("Notification" in window) || Notification.permission === "denied";
    setRunning(true);
    $("#etaBox").hidden = true;
    $("#translateDone").hidden = true;
    translationClock = { started: performance.now(), total: 0, processed: 0, measuredSeconds: 0, jobs: new Map(), scanTotal: 1, scanDone: 0 };
    $("#translationTimer").hidden = false;
    $("#translationPhase").textContent = "Scanning pages";
    $("#translationEstimate").textContent = "Estimating after the first translation batch";
    paintTranslationClock();
    var clockInterval = setInterval(paintTranslationClock, 1000);
    $("#log").textContent = "";
    $(".log").open = true;
    var list = $("#pageList");
    // Keep references to the rows this run creates, so a re-render of the
    // list (e.g. the website being re-opened) can never break the run.
    function addRow(url, status, text) {
      var li = document.createElement("li");
      li.innerHTML = pageItem(url, status, text);
      list.appendChild(li);
      return li;
    }
    list.innerHTML = "";
    var homeRow = addRow(site.url, "run", "opening…");
    var max = state.draft.maxPages;
    var seen = {}, queue = [], scanned = 0, skipped = 0, failed = 0;
    function enqueue(u) {
      var key = pageKey(u);
      if (seen[key] || Object.keys(seen).length >= max) return;
      seen[key] = true;
      queue.push({ url: u, row: addRow(u, "wait", "") });
      translationClock.scanTotal = Object.keys(seen).length;
      $("#pagesCount").textContent = "(" + Object.keys(seen).length + " of up to " + max + ")";
    }

    log("Opening " + site.url + " …");
    api("POST", "/api/sites/" + site.id + "/discover", { maxPages: max }).then(function (data) {
      var home = data.home;
      scanned = 1;
      translationClock.scanDone = 1;
      seen[pageKey(home.url)] = true;
      seen[pageKey(site.url)] = true;
      homeRow.innerHTML = pageItem(home.url, "ok", home.strings + " texts");
      log((site.scope && site.scope.ask ? "Start page " + home.url : "Home page") + ": " + home.strings + " texts, " + data.images + " image(s). " + data.linksFound + " links on it" +
        (data.sitemapPages ? ", " + data.sitemapPages + " pages in sitemap.xml" : "") + ". Scanning up to " + max + " pages, following links on every page.");
      if (home.clientRendered) log("Note: this site builds its pages with JavaScript, so some text only appears in the browser. The header script reports that text and it gets translated on the next run.");
      if (data.switchers && data.switchers.length) log("Found an existing language switcher: " + data.switchers.map(function (w) { return w.name; }).join(", ") + ". See step 4.");
      data.pages.forEach(enqueue);
      function worker() {
        if (state.stop || !queue.length) return Promise.resolve();
        var item = queue.shift();
        item.row.innerHTML = pageItem(item.url, "run", "scanning…");
        return api("POST", "/api/sites/" + site.id + "/scan", { url: item.url }).then(function (r) {
          if (r.ok === false) throw new Error(r.error);
          scanned++;
          item.row.innerHTML = pageItem(r.url, "ok", r.strings + " texts" + (r.images ? " · " + r.images + " img" : ""));
          seen[pageKey(r.url)] = true;
          (r.links || []).forEach(enqueue); // follow links found on this page too
        }).catch(function (e) {
          skipped++;
          item.row.innerHTML = pageItem(item.url, "bad", "skipped");
          log("Skipped " + item.url + ": " + e.message);
        }).then(function () { translationClock.scanDone++; return worker(); });
      }
      return Promise.all([worker(), worker()]);
    }).then(function () {
      if (state.stop) throw new Error("Stopped.");
      translationClock.scanFinished = true;
      if (scanned > 1) rememberRate("secPerPage", (performance.now() - translationClock.started) / 1000 / (scanned + skipped));
      log("Scanned " + scanned + " page(s)" + (skipped ? ", skipped " + skipped : "") + ".");
      return api("GET", "/api/sites/" + site.id).then(function (d) {
        if (state.site && state.site.id === site.id) { state.site.detected = d.site.detected; state.site.images = d.site.images; renderDetected(); }
      });
    }).then(function () {
      if (readImgs) {
        $("#translationPhase").textContent = "Reading images";
        return readImages(site);
      }
    }).then(function () {
      if (state.stop) throw new Error("Stopped.");
      log("Starting translation" + (useChrome ? " (Chrome's built-in translator first, LibreTranslate for the rest)" : " (LibreTranslate)") + "…");
      return api("POST", "/api/sites/" + site.id + "/jobs", { languages: site.languages.map(function (l) { return l.code; }) });
    }).then(function (data) {
      return translateJobs(data.jobs, chromeTranslators);
    }).then(function () {
      if (state.stop) { log("Stopped. Press Start to continue where it left off."); toast("Stopped."); return; }
      finished = true;
      translationClock.finished = true;
      log("Translation run finished. Checking approved text…");
    }).catch(function (e) {
      log("Error: " + e.message);
      if (/needs a login|sign in again in step 3/i.test(e.message)) $("#portalLogin").open = true;
      if (e.message !== "Stopped.") toast(e.message, true);
      if (homeRow.querySelector(".run")) homeRow.innerHTML = pageItem(site.url, "bad", "failed");
    }).then(function () {
      clearInterval(clockInterval);
      paintTranslationClock();
      if (finished && translationClock.processed > 20) rememberRate("secPerText", translationClock.measuredSeconds / translationClock.processed);
      $("#translationPhase").textContent = state.stop ? "Stopped" : finished ? "Translation run finished" : "Run interrupted";
      $("#translationEstimate").textContent = "";
      setRunning(false);
      return api("GET", "/api/sites/" + site.id).then(function (d) {
        if (state.site && state.site.id === site.id) { state.site = d.site; state.settings = state.settings || d.site.settings; }
        var pct = coverage(d.site);
        if (finished && pct === 100) {
          toast("Done ✓ This website is translated.");
          setTabTitle("✓ Translated");
          $("#translationTimer").hidden = true;
        } else {
          setTabTitle(finished ? pct + "% translated" : "");
        }
        notifyDone(d.site, finished && pct === 100);
        if (finished) state.lastRun = { siteId: site.id, seconds: (performance.now() - translationClock.started) / 1000 };
        if (homeVisible) { renderSiteList(); return; }
        go(currentStep);
        renderLangProgressFromSite();
        loadSites();
      }).catch(function () {});
    });
  }

  // ---- Chrome's built-in translator (Translator API, desktop Chrome 138+) ----
  function chromeApi() {
    return typeof self !== "undefined" && "Translator" in self && self.isSecureContext ? self.Translator : null;
  }
  function chromeCode(code) {
    var c = code.toLowerCase();
    return c === "zh-tw" ? "zh-Hant" : c === "zh" ? "zh" : c === "pt-br" ? "pt" : c === "nb" ? "no" : c;
  }
  function withTimeout(p, ms, fallback) {
    return Promise.race([p.catch(function () { return fallback; }), sleep(ms).then(function () { return fallback; })]);
  }
  /**
   * Starts creating one translator per language during the click (a model
   * download needs a user action), then asks Chrome whether the language is
   * possible at all. No answer within 4 s, or "unavailable" → LibreTranslate.
   */
  function prepareChrome(languages) {
    var api = chromeApi(), out = {};
    languages.forEach(function (l) {
      var opts = { sourceLanguage: "en", targetLanguage: chromeCode(l.code) };
      var created;
      try {
        created = api.create({ sourceLanguage: opts.sourceLanguage, targetLanguage: opts.targetLanguage, monitor: function (m) {
          m.addEventListener("downloadprogress", function (e) { if (e.loaded < 1) $("#engineNote").textContent = "Chrome is downloading the " + l.name + " model: " + Math.round(e.loaded * 100) + "%"; });
        } });
      } catch (e) { created = Promise.reject(e); }
      created.catch(function () { /* handled below */ });
      var check;
      try { check = api.availability(opts); } catch (e) { check = Promise.resolve("unavailable"); }
      out[l.code] = withTimeout(check, 4000, "no-answer").then(function (a) {
        if (a === "no-answer") return { tr: null, why: "Chrome's translator did not respond in this browser" };
        if (a === "unavailable") return { tr: null, why: "Chrome cannot translate into this language" };
        return withTimeout(created, a === "available" ? 15000 : 90000, null).then(function (tr) {
          return { tr: tr, why: tr ? "" : "Chrome could not prepare the language model in time" };
        });
      });
    });
    return out;
  }

  function sameTags(a, b) {
    var tags = function (x) { return (x.match(/<\/?g\d+>/g) || []).sort().join(","); };
    return tags(a) === tags(b) && !/<(?!\/?g\d+>)[a-z\/!]/i.test(b);
  }
  /** Translates a job's texts in this browser; whatever Chrome cannot do is left for LibreTranslate. */
  function chromeJob(job, translatorPromise) {
    var name = langInfo(job.language).name;
    return translatorPromise.then(function (prep) {
      var tr = prep && prep.tr;
      if (!tr) { log(name + ": " + ((prep && prep.why) || "Chrome's translator is not available") + ", so LibreTranslate is used."); return; }
      var exclude = [], translated = 0;
      function round() {
        if (state.stop) return Promise.resolve();
        return api("POST", "/api/jobs/" + job.id + "/claim", { limit: 25, exclude: exclude }).then(function (d) {
          updateLangRow(job.language, d.job.done, d.job.total, "", null);
          recordTranslationProgress(job, d.job.done);
          if (!d.items.length) return;
          var results = [];
          var chain = Promise.resolve();
          d.items.forEach(function (item) {
            chain = chain.then(function () {
              if (state.stop) return;
              var tagged = /<g\d+>/.test(item.sourceText);
              var input = tagged ? item.sourceText : decodeText(item.sourceText);
              return withTimeout(tr.translate(input), 20000, "").then(function (out) {
                out = String(out || "").trim();
                if (!out || (tagged && !sameTags(item.sourceText, out))) { exclude.push(item.stringId); return; }
                results.push({ stringId: item.stringId, text: out });
              });
            });
          });
          return chain.then(function () {
            if (!results.length) return round();
            return api("POST", "/api/jobs/" + job.id + "/results", { results: results }).then(function (r) {
              translated += r.accepted;
              exclude = exclude.concat(r.rejected || []);
              updateLangRow(job.language, r.job.done, r.job.total, "", null);
              recordTranslationProgress(job, r.job.done);
              return round();
            });
          });
        });
      }
      return round().then(function () {
        log(name + ": Chrome translated " + translated + " text(s)" + (exclude.length ? "; " + exclude.length + " go to LibreTranslate" : "") + ".");
      });
    });
  }

  function translateJobs(jobs, chromeTranslators) {
    var index = 0;
    translationClock.total = jobs.reduce(function (total, job) { return total + job.total; }, 0);
    translationClock.lastProgress = performance.now();
    $("#translationPhase").textContent = "Translating text";
    if (!translationClock.total) $("#translationEstimate").textContent = "No pending text";
    else $("#translationEstimate").textContent = "About " + duration(translationClock.total * rate("secPerText", 0.35)) + " left (" + translationClock.total.toLocaleString() + " translations)";
    $("#langProgress").innerHTML = jobs.map(function (j) { return langRow(j.language, 0, j.total, ""); }).join("");
    function next() {
      if (state.stop || index >= jobs.length) return Promise.resolve();
      var job = jobs[index++];
      if (job.total === 0) {
        updateLangRow(job.language, 0, 0, "done", "already translated");
        log(langInfo(job.language).name + ": nothing new to translate.");
        return next();
      }
      log(langInfo(job.language).name + ": translating " + job.total + " texts…");
      var first = chromeTranslators && chromeTranslators[job.language] ? chromeJob(job, chromeTranslators[job.language]) : Promise.resolve();
      return first.then(function () { return stepJob(job, 0); }).then(next);
    }
    return next();
  }

  function stepJob(job, retries) {
    if (state.stop) return Promise.resolve();
    return api("POST", "/api/jobs/" + job.id + "/step").then(function (data) {
      var p = data.job;
      var finished = p.status === "completed" || p.status === "completed_with_errors" || p.status === "failed";
      recordTranslationProgress(job, p.done + p.failed, finished);
      updateLangRow(job.language, p.done, p.total, finished ? (p.failed || p.status === "failed" ? "err" : "done") : "",
        finished && p.failed ? p.done + " / " + p.total + " · " + p.failed + " failed" : null);
      if (p.status === "failed") { log(langInfo(job.language).name + " failed: " + (p.lastError || "unknown error")); return; }
      if (finished) {
        log(langInfo(job.language).name + ": done (" + p.done + " translated" + (p.failed ? ", " + p.failed + " failed" : "") + ").");
        return;
      }
      return stepJob(job, 0);
    }).catch(function (e) {
      if ((e.engine || e.status >= 500) && retries < 4) {
        var wait = 2000 * (retries + 1);
        log("Translation server busy (" + e.message + "). Retrying in " + wait / 1000 + "s…");
        return sleep(wait).then(function () { return stepJob(job, retries + 1); });
      }
      throw e;
    });
  }

  // ---- Text in images (OCR with tesseract.js, in this browser) ----
  var tesseractPromise = null;
  function loadTesseract() {
    if (window.Tesseract) return Promise.resolve(window.Tesseract);
    if (tesseractPromise) return tesseractPromise;
    tesseractPromise = new Promise(function (resolve, reject) {
      var sc = document.createElement("script");
      sc.src = "https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js";
      sc.onload = function () { resolve(window.Tesseract); };
      sc.onerror = function () { tesseractPromise = null; reject(new Error("Could not load the image-reading engine (tesseract.js). Check the internet connection.")); };
      document.head.appendChild(sc);
    });
    return tesseractPromise;
  }

  function hex(r, g, b) { return "#" + [r, g, b].map(function (v) { return ("0" + Math.round(v).toString(16)).slice(-2); }).join(""); }

  /** Background = average of a ring around the box; text = pixels furthest from it. */
  function boxColours(ctx, x, y, w, h, W, H) {
    var x0 = Math.max(0, Math.floor(x - 3)), y0 = Math.max(0, Math.floor(y - 3));
    var x1 = Math.min(W, Math.ceil(x + w + 3)), y1 = Math.min(H, Math.ceil(y + h + 3));
    var data = ctx.getImageData(x0, y0, Math.max(1, x1 - x0), Math.max(1, y1 - y0));
    var dw = data.width, dh = data.height, px = data.data;
    var br = 0, bg = 0, bb = 0, bn = 0;
    for (var yy = 0; yy < dh; yy++) for (var xx = 0; xx < dw; xx++) {
      if (yy > 1 && yy < dh - 2 && xx > 1 && xx < dw - 2) continue;
      var i = (yy * dw + xx) * 4; br += px[i]; bg += px[i + 1]; bb += px[i + 2]; bn++;
    }
    br /= bn || 1; bg /= bn || 1; bb /= bn || 1;
    var far = [], inside = 0;
    for (var y2 = 3; y2 < dh - 3; y2++) for (var x2 = 3; x2 < dw - 3; x2++) {
      var j = (y2 * dw + x2) * 4;
      var d = Math.abs(px[j] - br) + Math.abs(px[j + 1] - bg) + Math.abs(px[j + 2] - bb);
      inside++;
      if (d > 120) far.push(j);
    }
    var fr = 0, fg = 0, fb = 0;
    far.forEach(function (j) { fr += px[j]; fg += px[j + 1]; fb += px[j + 2]; });
    var n = far.length || 1;
    var text = far.length ? hex(fr / n, fg / n, fb / n) : ((br + bg + bb) / 3 > 128 ? "#111111" : "#ffffff");
    return { bg: hex(br, bg, bb), fg: text, bold: inside > 0 && far.length / inside > 0.24 };
  }

  function ocrImage(worker, site, item) {
    return fetch(T.base + "/api/sites/" + site.id + "/image-proxy?image=" + item.id, { credentials: "same-origin" }).then(function (res) {
      if (!res.ok) return res.json().catch(function () { return {}; }).then(function (d) { throw new Error(d.error || "HTTP " + res.status); });
      return res.blob();
    }).then(function (blob) { return createImageBitmap(blob); }).then(function (bmp) {
      var W = bmp.width, H = bmp.height;
      if (W < 120 || H < 40) return { width: W, height: H, lines: [] };
      var scale = W < 900 ? 2 : 1; // small images read better enlarged
      var canvas = document.createElement("canvas");
      canvas.width = W * scale; canvas.height = H * scale;
      var ctx = canvas.getContext("2d", { willReadFrequently: true });
      ctx.drawImage(bmp, 0, 0, canvas.width, canvas.height);
      return worker.recognize(canvas).then(function (r) {
        // Lines first; lines of the same size that sit under each other form
        // one block (a paragraph). A heading, a subtitle and a button stay
        // separate, each with its own colours.
        var raw = (r.data.lines || []).map(function (l) {
          var text = l.text.replace(/\s+/g, " ").trim().replace(/^[^A-Za-z0-9$€£%(]+|[^A-Za-z0-9%.!?)]+$/g, "");
          return { text: text, conf: l.confidence, b: l.bbox, h: l.bbox.y1 - l.bbox.y0 };
        }).filter(function (l) {
          var letters = (l.text.match(/[A-Za-z]/g) || []).length;
          var clean = (l.text.match(/[A-Za-z0-9 .,!?&'’%$:-]/g) || []).length / (l.text.length || 1);
          return l.conf >= 70 && letters >= 2 && clean >= 0.85 && /[A-Za-z]{2,}/.test(l.text);
        }).sort(function (a, b) { return a.b.y0 - b.b.y0; });
        var groups = [];
        raw.forEach(function (l) {
          var g = groups[groups.length - 1];
          var last = g && g.items[g.items.length - 1];
          var sameSize = last && Math.abs(l.h - last.h) / last.h < 0.25;
          var close = last && l.b.y0 - last.b.y1 < last.h * 0.9;
          var aligned = last && (Math.abs(l.b.x0 - last.b.x0) < last.h || Math.abs((l.b.x0 + l.b.x1) - (last.b.x0 + last.b.x1)) / 2 < last.h);
          if (g && sameSize && close && aligned) g.items.push(l); else groups.push({ items: [l] });
        });
        var lines = groups.map(function (g) {
          var x0 = Math.min.apply(null, g.items.map(function (l) { return l.b.x0; }));
          var y0 = Math.min.apply(null, g.items.map(function (l) { return l.b.y0; }));
          var x1 = Math.max.apply(null, g.items.map(function (l) { return l.b.x1; }));
          var y1 = Math.max.apply(null, g.items.map(function (l) { return l.b.y1; }));
          var col = boxColours(ctx, x0, y0, x1 - x0, y1 - y0, canvas.width, canvas.height);
          return { text: g.items.map(function (l) { return l.text; }).join(" "), x: x0 / scale, y: y0 / scale, w: (x1 - x0) / scale, h: (y1 - y0) / scale,
            n: g.items.length, bg: col.bg, fg: col.fg, bold: col.bold };
        });
        return { width: W, height: H, lines: lines };
      });
    });
  }

  function readImages(site) {
    return api("GET", "/api/sites/" + site.id + "/images").then(function (d) {
      var pending = d.pending || [];
      if (!pending.length) { log("Images: nothing new to read."); return; }
      $("#imageBlock").classList.remove("hidden");
      var row = $("#imageProgress"), done = 0, withText = 0;
      function show() {
        $(".bar i", row).style.width = Math.floor(done / pending.length * 100) + "%";
        $(".num", row).textContent = done + " / " + pending.length + (withText ? " · " + withText + " with text" : "");
      }
      show();
      log("Reading the text in " + pending.length + " image(s). The first time, the reader downloads about 10 MB.");
      return loadTesseract().then(function (Tesseract) { return Tesseract.createWorker("eng"); }).then(function (worker) {
        var chain = Promise.resolve();
        pending.forEach(function (item) {
          chain = chain.then(function () {
            if (state.stop) return;
            return ocrImage(worker, site, item).then(function (res) {
              if (res.lines.length) withText++;
              return api("POST", "/api/sites/" + site.id + "/images", { action: "ocr", imageId: item.id, width: res.width, height: res.height, lines: res.lines });
            }).catch(function (e) {
              log("Could not read image " + item.url + ": " + e.message);
              return api("POST", "/api/sites/" + site.id + "/images", { action: "ocr", imageId: item.id, failed: true, lines: [] }).catch(function () {});
            }).then(function () { done++; show(); });
          });
        });
        return chain.then(function () {
          worker.terminate();
          row.className = "lp done";
          log("Images: " + withText + " of " + pending.length + " contain text; that text is translated with the rest.");
        });
      });
    }).catch(function (e) {
      log("Images skipped: " + e.message);
    });
  }

  function engineNote() {
    var sel = $("#engineChoice");
    try { var saved = localStorage.getItem("weblingo:engine"); if (saved) sel.value = saved; } catch (e) { /* storage blocked */ }
    var note = $("#engineNote");
    if (chromeApi()) note.textContent = "Chrome's built-in translator is available in this browser (free, on this computer). The first use of a language downloads its model once.";
    else note.textContent = "Chrome's built-in translator is not available here (it needs desktop Chrome 138+ over HTTPS or localhost), so LibreTranslate translates everything.";
    sel.addEventListener("change", function () { try { localStorage.setItem("weblingo:engine", sel.value); } catch (e) { /* ignore */ } });
  }
  engineNote();

  // ---------------------------------------------------------------------------
  // Step 4: button position + preview
  // ---------------------------------------------------------------------------
  function radios(name) { return $$('input[name="' + name + '"]'); }
  function radioValue(name) { var r = $('input[name="' + name + '"]:checked'); return r ? r.value : ""; }
  function setRadio(name, value) { radios(name).forEach(function (r) { r.checked = r.value === value; }); }

  function renderSettings() {
    var s = state.settings || (state.site && state.site.settings);
    if (!s) return;
    setRadio("mode", s.mode);
    setRadio("position", s.position);
    setRadio("style", s.style);
    setRadio("theme", s.theme);
    setOffset("offsetX", s.offsetX);
    setOffset("offsetY", s.offsetY);
    $("#mobilePosition").value = s.mobilePosition || "";
    $("#selector").value = s.selector || "#weblingo-switcher";
    $("#insert").value = s.insert || "append";
    $("#accent").value = s.accent; $("#accentText").value = s.accent;
    $("#externalSelector").value = s.externalSelector || "";
    $("#englishFlag").value = s.englishFlag || "gb";
    if (s.mode === "external" && !s.externalSelector) {
      var det = state.site && state.site.detected && state.site.detected.switchers || [];
      if (det.length) $("#externalSelector").value = det[0].selector;
    }
    var dl = $("#defaultLanguage");
    dl.innerHTML = '<option value="">Original (English)</option>' + (state.site ? state.site.languages : []).map(function (l) {
      return '<option value="' + esc(l.code) + '">' + esc(l.name) + "</option>";
    }).join("");
    dl.value = s.defaultLanguage || "";
    toggleModeControls();
    renderDetected();
    renderSuggestions();
  }

  /**
   * "Your website already has this selector": ids/classes found in the
   * preview of the site (and switchers found while scanning), each with a
   * one-click "Use this selector".
   */
  function renderSuggestions() {
    var c = state.candidates;
    var scanFound = (state.site && state.site.detected && state.site.detected.switchers || []).map(function (w) {
      return { selector: w.selector, kind: w.selector.charAt(0) === "#" ? "id" : w.selector.charAt(0) === "." ? "class" : "selector", why: w.name + " (found while scanning)" };
    });
    function box(el, input, list, title, empty) {
      if (!c) { el.hidden = false; el.innerHTML = '<p class="muted small">Looking for selectors on your website…</p>'; return; }
      var current = $(input).value.trim();
      el.hidden = false;
      if (!list.length) { el.innerHTML = "<h4>" + title + "</h4><p>" + empty + "</p>"; return; }
      el.innerHTML = "<h4>" + title + "</h4><p>Your website already has " + (list.length === 1 ? "this selector" : "these selectors") +
        ". Do you want to use " + (list.length === 1 ? "it" : "one of them") + "?</p><ul>" +
        list.map(function (s) {
          var inUse = s.selector === current;
          return '<li' + (inUse ? ' class="in-use"' : "") + '><span class="kind">' + esc(s.kind === "id" ? "ID" : s.kind === "class" ? "Class" : "Selector") + "</span><code>" + esc(s.selector) +
            '</code><span class="why">' + esc(s.why) + (s.count > 1 ? " · " + s.count + " on the page" : "") + "</span>" +
            (inUse ? '<span class="sel-status ok">✓ In use</span>' : '<button type="button" class="btn btn-sm btn-primary" data-pick="' + esc(s.selector) + '">Use this selector</button>') + "</li>";
        }).join("") + "</ul>";
      $$("[data-pick]", el).forEach(function (b) {
        b.addEventListener("click", function () {
          $(input).value = b.getAttribute("data-pick");
          settingsChanged();
          toast("Using " + b.getAttribute("data-pick") + ". The preview highlights it.");
        });
      });
    }
    var seen = {};
    var ext = scanFound.concat(c ? c.external : []).filter(function (s) { if (seen[s.selector]) return false; seen[s.selector] = true; return true; });
    box($("#extSuggest"), "#externalSelector", ext, "Language control on your website",
      "No language switcher was found on this page. Give your switcher an ID (for example <code>id=\"langMenu\"</code>) and enter <code>#langMenu</code> below, or choose “Floating on screen”.");
    box($("#inlineSuggest"), "#selector", c ? c.inline : [], "Places on your website for the button",
      "No menu or header with an ID or class was found. Add <code>&lt;div id=\"weblingo-switcher\"&gt;&lt;/div&gt;</code> where the button should go.");
  }

  function toggleModeControls() {
    var mode = radioValue("mode");
    offsetLabels();
    $("#floatingControls").hidden = mode !== "floating";
    $("#inlineControls").hidden = mode !== "inline";
    $("#externalControls").hidden = mode !== "external";
    if (mode === "external" && !$("#externalSelector").value) {
      var det = state.site && state.site.detected && state.site.detected.switchers || [];
      if (det.length) $("#externalSelector").value = det[0].selector;
    }
  }

  function readSettings() {
    return {
      mode: radioValue("mode") || "floating",
      position: radioValue("position") || "bottom-right",
      mobilePosition: $("#mobilePosition").value,
      offsetX: readOffset("offsetX"),
      offsetY: readOffset("offsetY"),
      selector: $("#selector").value.trim() || "#weblingo-switcher",
      insert: $("#insert").value,
      style: radioValue("style") || "pill",
      accent: $("#accent").value,
      theme: radioValue("theme") || "auto",
      defaultLanguage: $("#defaultLanguage").value,
      externalSelector: $("#externalSelector").value.trim(),
      englishFlag: $("#englishFlag").value,
      onDeviceOnly: !!(state.settings && state.settings.onDeviceOnly),
      scanScope: (state.settings || (state.site && state.site.settings) || {}).scanScope || "",
      completed: !!((state.settings || (state.site && state.site.settings) || {}).completed)
    };
  }

  var saveTimer = null;
  function settingsChanged() {
    toggleModeControls();
    state.settings = readSettings();
    paintQuick("offsetX");
    paintQuick("offsetY");
    renderDetected();
    renderSuggestions();
    renderPreview();
    $("#saveState").textContent = "Saving…";
    clearTimeout(saveTimer);
    saveTimer = setTimeout(saveSettings, 500);
  }

  function saveSettings() {
    saveTimer = null;
    if (!state.site) return;
    var siteId = state.site.id;
    var snapshot = state.settings;
    api("PUT", "/api/sites/" + siteId + "/settings", snapshot).then(function (data) {
      if (!state.site || state.site.id !== siteId || state.settings !== snapshot) return;
      state.site.settings = data.settings;
      resetConsoleCache();
      $("#saveState").textContent = "✓ Saved. Live on websites that use the header script within a minute.";
    }).catch(function (e) {
      if (!state.site || state.site.id !== siteId || state.settings !== snapshot) return;
      $("#saveState").textContent = "Not saved: " + e.message;
      toast(e.message, true);
    });
  }

  ["mode", "position", "style", "theme"].forEach(function (n) { radios(n).forEach(function (r) { r.addEventListener("change", settingsChanged); }); });
  $("#externalSelector").addEventListener("input", settingsChanged);
  ["#mobilePosition", "#insert", "#defaultLanguage", "#englishFlag"].forEach(function (sel) { $(sel).addEventListener("change", settingsChanged); });
  $("#selector").addEventListener("input", settingsChanged);
  function setOffset(axis, value) {
    value = Math.min(2000, Math.max(0, Math.round(Number(value) || 0)));
    $("#" + axis).value = value;
    $("#" + axis + "Slider").value = value;
    paintQuick(axis);
  }
  // The typed number is the saved value; the slider only covers 0–400 px.
  function readOffset(axis) {
    var input = $("#" + axis);
    var v = input.value !== "" && input.validity.valid ? Number(input.value) : Number($("#" + axis + "Slider").value);
    return Math.min(2000, Math.max(0, Math.round(v || 0)));
  }
  function paintQuick(axis) {
    var v = String(readOffset(axis));
    $$('.quick[data-axis="' + axis + '"] button').forEach(function (b) { b.classList.toggle("on", b.getAttribute("data-px") === v); });
  }
  // Labels say which edge each distance is measured from, for the chosen position.
  function offsetLabels() {
    var pos = (radioValue("position") || "bottom-right").split("-");
    var v = pos[0], hz = pos[1];
    $("#offsetXLabel").textContent = hz === "left" ? "From the left edge" : hz === "right" ? "From the right edge" : "Horizontal (centred)";
    $("#offsetYLabel").textContent = v === "top" ? "From the top edge" : v === "bottom" ? "From the bottom edge" : "Vertical (centred)";
    [["offsetX", hz === "center"], ["offsetY", v === "middle"]].forEach(function (a) {
      $("#" + a[0] + "Field").classList.toggle("unused", a[1]);
      $("#" + a[0] + "Note").hidden = !a[1];
    });
  }
  $$(".quick button").forEach(function (b) {
    b.addEventListener("click", function () {
      setOffset(b.parentNode.getAttribute("data-axis"), b.getAttribute("data-px"));
      settingsChanged();
    });
  });
  ["offsetX", "offsetY"].forEach(function (axis) {
    var input = $("#" + axis);
    var slider = $("#" + axis + "Slider");
    input.addEventListener("input", function () {
      if (input.value !== "" && input.validity.valid) {
        slider.value = input.value;
        settingsChanged();
      }
    });
    input.addEventListener("change", function () {
      setOffset(axis, input.value === "" ? slider.value : input.value);
      settingsChanged();
    });
    slider.addEventListener("input", function () {
      setOffset(axis, slider.value);
      settingsChanged();
    });
  });
  $("#accent").addEventListener("input", function () { $("#accentText").value = this.value; settingsChanged(); });
  $("#accentText").addEventListener("input", function () {
    if (/^#[0-9a-f]{6}$/i.test(this.value)) { $("#accent").value = this.value.toLowerCase(); settingsChanged(); }
  });
  $$("#selectorChips .chip").forEach(function (b) {
    b.addEventListener("click", function () { $("#selector").value = b.getAttribute("data-selector"); settingsChanged(); });
  });
  radios("device").forEach(function (r) {
    r.addEventListener("change", function () {
      $("#previewStage").classList.toggle("mobile", radioValue("device") === "mobile");
      $("#deviceLabel").textContent = radioValue("device") === "mobile" ? "Phone view (375 px)" : "Desktop view";
      setTimeout(renderPreview, 300);
    });
  });

  var previewTimer = null;
  function loadPreview(force) {
    var frame = $("#preview");
    if (!state.site || (!force && frame.dataset.site === String(state.site.id))) return;
    state.previewReady = false;
    state.candidates = null;
    renderSuggestions();
    frame.dataset.site = state.site.id;
    $("#previewUrl").textContent = state.site.url.replace(/^https?:\/\//, "");
    $("#previewUrl").href = state.site.url;
    $("#previewNote").textContent = "Loading " + state.site.url + "…";
    frame.src = T.base + "/preview?site=" + state.site.id;
  }
  $("#refreshPreview").addEventListener("click", function () { loadPreview(true); });
  function renderPreview() {
    if (!state.site || currentStep !== "button") return;
    clearTimeout(previewTimer);
    previewTimer = setTimeout(function () {
      var frame = $("#preview");
      if (!state.previewReady || !frame.contentWindow || !state.site || currentStep !== "button") return;
      var s = state.settings || state.site.settings;
      var enFlag = T.base + "/assets/flags/" + (s.englishFlag === "us" ? "us" : "gb") + ".svg";
      var languages = [{ code: "en", name: "English", nativeName: "English", rtl: false, count: null, flag: enFlag }].concat(state.site.languages.map(function (l) {
        return { code: l.code, name: l.name, nativeName: l.nativeName, rtl: l.rtl, count: l.approved, version: "preview", flag: l.flag };
      }));
      var preset = {
        key: "preview", api: "", design: true,
        config: { ok: true, project: state.site.name, sourceLanguage: "en", languages: languages, widget: s },
        dictionaries: {},
        options: { debug: false, reportMissing: false, observe: false, instant: false }
      };
      languages.forEach(function (l) { if (l.flag) l.flag = new URL(l.flag, location.href).href; });
      frame.contentWindow.postMessage({ type: "weblingo:render", preset: preset }, "*");
    }, 60);
  }

  window.addEventListener("message", function (e) {
    if (e.source !== $("#preview").contentWindow || e.origin !== "null" || !e.data || !state.site) return;
    if (e.data.type === "weblingo:ready" && e.data.site === state.site.id) {
      state.previewReady = !e.data.failed;
      if (e.data.failed) { $("#previewNote").textContent = "Could not load this site. Try Reload or the console test."; return; }
      if (e.data.url) $("#previewUrl").textContent = String(e.data.url).replace(/^https?:\/\//, "");
      if (e.data.switchers.length) {
        state.site.detected = { switchers: e.data.switchers };
        renderDetected();
      }
      state.candidates = e.data.candidates || { external: [], inline: [] };
      renderSuggestions();
      renderPreview();
    }
    if (currentStep !== "button" || !state.previewReady) return;
    if (e.data.type === "weblingo:match") {
      var stEl = e.data.external ? $("#externalStatus") : $("#selectorStatus");
      if (e.data.selector) {
        stEl.textContent = e.data.found ? "✓ found on your website" : "✕ not found on this page";
        stEl.className = "sel-status " + (e.data.found ? "ok" : "bad");
      } else {
        stEl.textContent = "";
      }
      var note = e.data.selector ? (e.data.found ? "Found " : "Could not find ") + e.data.selector + ". " : "Drag the floating button to place it. ";
      if (e.data.external && e.data.found) note += "Click the language control to test it. ";
      $("#previewNote").textContent = note + "Snapshot of " + state.site.url +
        (e.data.hasTranslations ? " • Approved translations only. Site scripts are paused." : " • Translate the site first to test language changes.");
    }
    if (e.data.type === "weblingo:position") {
      setRadio("mode", "floating");
      setRadio("position", e.data.position);
      setOffset("offsetX", e.data.offsetX);
      setOffset("offsetY", e.data.offsetY);
      $("#mobilePosition").value = "";
      settingsChanged();
    }
  });

  // ---------------------------------------------------------------------------
  // Step 5: scripts, console test, install check
  // ---------------------------------------------------------------------------
  function renderStandaloneTag() {
    if (!state.site) return;
    var page = new URL(state.site.url);
    var file = state.site.fileName;
    var script = new URL($("#scriptFolder").value + file, page);
    $("#standaloneTag").textContent = '<script src="' + script.pathname + '" defer></script>';
    $("#scriptAddress").textContent = "Expected file URL: " + script.href;
  }
  $("#scriptFolder").addEventListener("change", renderStandaloneTag);
  function loadScripts() {
    if (!state.site) return;
    var site = state.site;
    $("#portalTestHelp").hidden = !site.settings.onDeviceOnly;
    $("#consoleSiteLink").href = site.url;
    $("#consoleSiteLink").textContent = site.url;
    $("#checkUrl").value = $("#checkUrl").value && $("#checkUrl").dataset.site === String(site.id) ? $("#checkUrl").value : site.url;
    $("#checkUrl").dataset.site = String(site.id);
    $("#checkResult").innerHTML = "";
    renderStandaloneTag();
    api("GET", "/api/sites/" + site.id + "/scripts").then(function (d) {
      $("#loaderCode").textContent = d.loader;
      $("#wordpressCode").textContent = d.wordpress;
      $("#consoleLoader").textContent = d.consoleLoader;
      $("#downloadStandalone").href = d.downloadUrl;
      state.consoleUrl = d.consoleUrl;
      renderBuilds(d.builds || []);
      prepareConsole().catch(function () { /* shown when the button is clicked */ });
    }).catch(function (e) { toast(e.message, true); });
  }

  function renderBuilds(builds) {
    var body = $("#buildTable tbody");
    if (!builds.length) { body.innerHTML = '<tr><td colspan="5" class="muted">No scripts generated yet.</td></tr>'; return; }
    var names = { console: "Console test", standalone: "Standalone file", loader: "Header script" };
    body.innerHTML = builds.map(function (b) {
      var langs = [];
      try { langs = JSON.parse(b.languages); } catch (e) { langs = []; }
      return "<tr><td>" + esc(b.created_at) + "</td><td>" + esc(names[b.kind] || b.kind) + "</td><td>" + esc(langs.join(", ")) + "</td><td>" +
        Math.round(b.size_bytes / 1024) + " KB</td><td><code>" + esc(b.version) + "</code></td></tr>";
    }).join("");
  }

  // The console script is prepared when step 5 opens, so the copy happens
  // straight from the click (browsers refuse clipboard writes after a delay).
  var consoleCache = { siteId: null, text: null, loading: null };
  function resetConsoleCache() { consoleCache = { siteId: null, text: null, loading: null }; }
  function prepareConsole() {
    if (!state.site) return Promise.resolve(null);
    var id = state.site.id;
    if (consoleCache.siteId === id && consoleCache.text) return Promise.resolve(consoleCache.text);
    if (consoleCache.siteId === id && consoleCache.loading) return consoleCache.loading;
    consoleCache = { siteId: id, text: null, loading: null };
    consoleCache.loading = fetch(T.base + "/api/sites/" + id + "/console", { credentials: "same-origin" }).then(function (res) {
      if (!res.ok) throw new Error("Could not build the console script (HTTP " + res.status + ").");
      return res.text();
    }).then(function (text) {
      if (consoleCache.siteId === id) consoleCache.text = text;
      return text;
    }, function (e) {
      if (consoleCache.siteId === id) consoleCache.loading = null;
      throw e;
    });
    return consoleCache.loading;
  }

  $("#copyConsole").addEventListener("click", function () {
    if (!state.site) return;
    var btn = this;
    if (state.saving) { toast("Wait for portal mode to finish saving."); return; }
    var hasTranslations = state.site.settings.onDeviceOnly || state.site.languages.some(function (l) { return l.approved > 0; });
    function done(text) {
      return copyText(text).then(function () {
        toast(hasTranslations ? "Console test script copied (" + Math.round(text.length / 1024) + " KB). Paste it in the website's console." : "Copied, but nothing is translated yet: run step 3 first.", !hasTranslations);
      });
    }
    var job;
    if (consoleCache.siteId === state.site.id && consoleCache.text) {
      job = done(consoleCache.text);
    } else {
      btn.disabled = true;
      btn.textContent = "Preparing…";
      job = prepareConsole().then(done);
    }
    job.catch(function (e) {
      toast(e.message === "copy failed" ? "Your browser blocked copying. Click the button again." : e.message, true);
    }).then(function () {
      btn.disabled = false;
      btn.textContent = "Copy console test script";
    });
  });

  $$(".copy").forEach(function (b) {
    b.addEventListener("click", function () {
      var text = $("#" + b.getAttribute("data-copy")).textContent;
      copyText(text).then(function () {
        b.textContent = "Copied ✓";
        setTimeout(function () { b.textContent = "Copy"; }, 1600);
      }).catch(function () { toast("Copy failed: select the text and copy it manually.", true); });
    });
  });

  $$(".tabs [role=tab]").forEach(function (tab) {
    tab.addEventListener("click", function () {
      $$(".tabs [role=tab]").forEach(function (t) { t.setAttribute("aria-selected", t === tab ? "true" : "false"); });
      $$("[data-tabpanel]").forEach(function (p) { p.hidden = p.getAttribute("data-tabpanel") !== tab.getAttribute("data-tab"); });
    });
  });

  $("#downloadStandalone").addEventListener("click", function () { setTimeout(loadScripts, 1500); });

  $("#checkInstall").addEventListener("click", function () {
    if (!state.site) return;
    var btn = this;
    btn.disabled = true;
    var out = $("#checkResult");
    out.innerHTML = '<li class="muted">Checking…</li>';
    api("POST", "/api/sites/" + state.site.id + "/check", { url: normalizeUrl($("#checkUrl").value) }).then(function (r) {
      var items = [];
      function item(ok, text) { items.push('<li><span class="ic ' + (ok ? "ok" : "bad") + '">' + (ok ? "✓" : "✕") + "</span><span>" + text + "</span></li>"); }
      if (r.standaloneError) {
        item(false, esc(r.standaloneUrl) + " — " + esc(r.standaloneError) + " Upload the latest standalone file at this address or correct the script path.");
      } else {
        item(r.installed || r.standaloneInline, r.installed ? "The WebLingo script for this website is on the page." : r.standaloneInline ? "A standalone WebLingo file is on the page." : "The script for this website was not found on " + esc(r.url) + ".");
      }
      if (!r.installed && r.widgetScriptFound) item(false, "A widget.js script is on the page, but with a different website key.");
      if (r.inlineTargetFound === true) item(true, "The placement element was found in the page HTML.");
      if (r.inlineTargetFound === false) item(false, "The placement element (" + esc(state.site.settings.selector) + ") was not found in the page HTML. If the menu is built by JavaScript it may still work: use the console test.");
      out.innerHTML = items.join("");
    }).catch(function (e) {
      out.innerHTML = '<li><span class="ic bad">✕</span><span>' + esc(e.message) + "</span></li>";
    }).then(function () { btn.disabled = false; });
  });

  // ---------------------------------------------------------------------------
  // Step 6: review translations
  // ---------------------------------------------------------------------------
  var reviewTimer = null;
  function loadReview() {
    if (!state.site) return;
    var sel = $("#reviewLang");
    var langs = state.site.languages;
    if (sel.dataset.site !== String(state.site.id)) {
      sel.innerHTML = langs.map(function (l) { return '<option value="' + esc(l.code) + '">' + esc(l.name) + "</option>"; }).join("");
      sel.dataset.site = String(state.site.id);
    }
    var lang = sel.value;
    if (!lang) { $("#reviewTable").innerHTML = '<p class="muted">No languages.</p>'; return; }
    var rtl = langInfo(lang).rtl;
    $("#reviewTable").innerHTML = '<p class="muted">Loading…</p>';
    api("GET", "/api/sites/" + state.site.id + "/translations?lang=" + encodeURIComponent(lang) + "&q=" + encodeURIComponent($("#reviewSearch").value.trim())).then(function (d) {
      if (!d.rows.length) { $("#reviewTable").innerHTML = '<p class="muted">No texts yet. Run step 3 first.</p>'; return; }
      $("#reviewTable").innerHTML = (d.total > d.rows.length ? '<p class="muted small">Showing ' + d.rows.length + " of " + d.total + ". Use search to find others.</p>" : "") +
        d.rows.map(function (r) {
          var status = r.status || "missing";
          return '<div class="rv" data-id="' + r.stringId + '"><div><div class="src">' + esc(decodeText(r.sourceText)) + '</div><span class="st ' + esc(status) + '">' + esc(status) + "</span></div>" +
            '<textarea dir="' + (rtl ? "rtl" : "ltr") + '" lang="' + esc(lang) + '" rows="2">' + esc(r.translatedText && status !== "failed" ? decodeText(r.translatedText) : "") + "</textarea>" +
            '<button class="btn btn-ghost btn-sm" type="button">Save</button></div>';
        }).join("");
      $$("#reviewTable .rv").forEach(function (row) {
        $("button", row).addEventListener("click", function () {
          var btn = this;
          btn.disabled = true;
          api("POST", "/api/sites/" + state.site.id + "/translations", { stringId: parseInt(row.getAttribute("data-id"), 10), lang: lang, text: encodeText($("textarea", row).value) }).then(function () {
            $(".st", row).textContent = "approved";
            $(".st", row).className = "st approved";
            delete $("#preview").dataset.site;
            loadSites();
            resetConsoleCache();
            btn.textContent = "Saved ✓";
            setTimeout(function () { btn.textContent = "Save"; }, 1500);
          }).catch(function (e) { toast(e.message, true); }).then(function () { btn.disabled = false; });
        });
      });
    }).catch(function (e) { $("#reviewTable").innerHTML = '<p class="muted">' + esc(e.message) + "</p>"; });
  }
  $("#reviewLang").addEventListener("change", loadReview);

  function loadImages() {
    if (!state.site) return;
    var site = state.site, box = $("#imageList");
    box.innerHTML = '<p class="muted">Loading…</p>';
    api("GET", "/api/sites/" + site.id + "/images").then(function (d) { renderImages(site, d.images || []); })
      .catch(function (e) { box.innerHTML = '<p class="muted">' + esc(e.message) + "</p>"; });
  }

  function renderImages(site, images) {
    var box = $("#imageList");
    if (!images.length) { box.innerHTML = '<p class="muted">No images found yet. Run step 3 (with "Read and translate text inside images" ticked).</p>'; return; }
    var statusText = { "new": "not read yet", ocr_done: "text found", no_text: "no text", failed: "could not read", skipped: "skipped" };
    box.innerHTML = images.map(function (img) {
      var langs = site.languages.map(function (l) {
        var has = img.overrides && img.overrides[l.code];
        return '<div class="ov">' + flag(l.code) + '<span>' + esc(l.name) + "</span>" +
          (has ? '<a href="' + esc(has) + '" target="_blank" rel="noopener">uploaded</a><button type="button" class="btn btn-ghost btn-sm" data-del="' + esc(l.code) + '">Remove</button>'
               : '<label class="btn btn-ghost btn-sm upl">Upload translated image<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" data-up="' + esc(l.code) + '" hidden></label>') + "</div>";
      }).join("");
      return '<div class="img-item" data-img="' + img.id + '"><img class="thumb" loading="lazy" src="' + esc(img.url) + '" alt="' + esc(img.alt || "") + '">' +
        '<div class="img-body"><div class="row"><b>' + esc(statusText[img.status] || img.status) + "</b>" + (img.isLogo ? ' <span class="badge">logo</span>' : "") +
        '<label class="check-row small"><input type="checkbox" data-en ' + (img.enabled ? "checked" : "") + "> Translate this image</label>" +
        (img.status !== "new" ? '<button type="button" class="btn btn-ghost btn-sm" data-reset>Read again</button>' : "") + "</div>" +
        (img.lines.length ? '<div class="small muted">Text: ' + img.lines.map(esc).join(" · ") + "</div>" : "") +
        '<div class="small muted ellip">' + esc(img.url) + "</div>" +
        (img.status === "ocr_done" || Object.keys(img.overrides || {}).length
          ? '<div class="ovs">' + langs + "</div>"
          : '<details class="small"><summary>Upload translated versions</summary><div class="ovs">' + langs + "</div></details>") + "</div></div>";
    }).join("");
    function post(id, body) {
      body.imageId = id;
      return api("POST", "/api/sites/" + site.id + "/images", body).then(function (d) { renderImages(site, d.images); }).catch(function (e) { toast(e.message, true); });
    }
    $$(".img-item", box).forEach(function (item) {
      var id = parseInt(item.getAttribute("data-img"), 10);
      $("[data-en]", item).addEventListener("change", function () { post(id, { action: this.checked ? "enable" : "disable" }); });
      var reset = $("[data-reset]", item);
      if (reset) reset.addEventListener("click", function () { post(id, { action: "reset" }).then(function () { toast("It will be read again on the next Start translation."); }); });
      $$("[data-del]", item).forEach(function (b) { b.addEventListener("click", function () { post(id, { action: "deleteOverride", lang: b.getAttribute("data-del") }); }); });
      $$("[data-up]", item).forEach(function (input) {
        input.addEventListener("change", function () {
          if (!input.files[0]) return;
          var fd = new FormData();
          fd.append("imageId", id); fd.append("lang", input.getAttribute("data-up")); fd.append("file", input.files[0]);
          fetch(T.base + "/api/sites/" + site.id + "/image-upload", { method: "POST", body: fd, credentials: "same-origin", headers: { "X-CSRF-Token": T.csrf } })
            .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d.error || "Upload failed"); return d; }); })
            .then(function (d) { toast("Translated image saved. It replaces the original for that language."); resetConsoleCache(); renderImages(site, d.images); })
            .catch(function (e) { toast(e.message, true); });
        });
      });
    });
  }
  $("#reviewSearch").addEventListener("input", function () { clearTimeout(reviewTimer); reviewTimer = setTimeout(loadReview, 300); });

  // ---------------------------------------------------------------------------
  // Boot
  // ---------------------------------------------------------------------------
  function checkHealth() {
    var el = $("#engineStatus");
    fetch(T.base + "/api/health", { credentials: "same-origin" }).then(function (r) { return r.json(); }).then(function (h) {
      var engine = h.translationEngine || {};
      el.className = "status " + (h.ok ? "ok" : "bad");
      el.lastElementChild.textContent = !h.database ? "Database offline" : engine.online ? "Engine online" + (engine.latencyMs ? " · " + engine.latencyMs + " ms" : "") : "Translation engine offline";
      el.title = engine.error || "";
    }).catch(function () {
      el.className = "status bad";
      el.lastElementChild.textContent = "Server unreachable";
    });
  }

  api("GET", "/api/languages").then(function (d) {
    state.catalog = d.languages;
    rememberFlags(d.languages);
    renderLanguages();
  }).catch(function () { renderLanguages(); });

  $("#maxPages").addEventListener("change", function () { state.draft.maxPages = Math.max(1, Math.min(T.maxPages, parseInt(this.value, 10) || 10)); });
  state.draft.maxPages = parseInt($("#maxPages").value, 10) || 15;

  renderLanguages();
  checkHealth();
  setInterval(checkHealth, 60000);
  loadSites().then(function () {
    var m = /[?&]site=(\d+)/.exec(location.search);
    if (m) openSite(parseInt(m[1], 10));
    else if (homeVisible) renderSiteList(); // Home was opened while the list loaded: stay there
    else if (state.sites.length) showHome();
    else go("site");
  });
})();
