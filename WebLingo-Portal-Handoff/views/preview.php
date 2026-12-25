<?php
// A public-page snapshot runs in an opaque sandbox even when opened directly.
$nonce = base64_encode(random_bytes(24));
header("Content-Security-Policy: sandbox allow-scripts; default-src 'none'; script-src 'nonce-$nonce'; style-src 'unsafe-inline' https: http:; img-src https: http: data:; font-src https: http: data:; form-action 'none'; frame-ancestors 'self'; base-uri http: https:");
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');
$failed = false;
$switchers = array();
try {
    if (ScriptBuilder::settingsFor($project)['onDeviceOnly']) throw new Exception('The portal needs a signed-in browser.');
    // Signed in with a test account (step 3)? Show the signed-in portal page.
    PortalSession::apply($project);
    try {
        $page = Extractor::fetchHtml($project['base_url']);
    } finally {
        PortalSession::persist($project);
    }
    if (!PortalSession::isStartPage($project, $page['finalUrl'])) throw new Exception('The site redirected outside the project section.');
    if (trim($page['html']) === '') throw new Exception('Empty page');
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8">' . $page['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $switchers = Extractor::detectSwitchers($page['html'], $doc);
    $xpath = new DOMXPath($doc);
    foreach ($xpath->query('//script|//base|//iframe|//frame|//object|//embed|//meta|//link[not(@rel="stylesheet")]|//noscript') as $el) {
        $el->parentNode->removeChild($el);
    }
    foreach ($xpath->query('//@*') as $attr) {
        if (preg_match('/^(on|nonce$|autofocus$|action$|formaction$|srcdoc$|ping$)/i', $attr->name)) {
            $attr->ownerElement->removeAttributeNode($attr);
        }
    }
    $html = $doc->saveHTML($doc->documentElement);
    $base = $page['finalUrl'];
} catch (Throwable $e) {
    $failed = true;
    $base = $project['base_url'];
    $html = '<body style="font:16px system-ui;padding:28px"><h2>Preview unavailable</h2><p>Check the website address or use the console test in step 5.</p></body>';
}
?>
<!doctype html>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<base href="<?= h($base) ?>">
<script nonce="<?= h($nonce) ?>">
(function () {
  var highlighted = null;
  var previewTrigger = null;
  // Keep the approved dictionary inside the sandbox. Never send a project key.
  var translations = <?= json_encode($failed ? null : ScriptBuilder::presetData($project), JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
  function runWidget() {
<?= str_ireplace('</script', '<\/script', file_get_contents(__DIR__ . '/../widget.js')) ?>
  }
  document.addEventListener("click", function (event) {
    if (event.target.closest("a,area")) event.preventDefault();
  }, true);
  window.addEventListener("message", function (event) {
    if (event.source !== parent || parent === window || !event.data || event.data.type !== "weblingo:render") return;
    if (window.WebLingo && window.WebLingo.remove) window.WebLingo.remove();
    if (previewTrigger) {
      previewTrigger.node.removeAttribute("data-weblingo-preview");
      ["aria-expanded", "aria-haspopup", "aria-busy"].forEach(function (name, i) {
        var old = previewTrigger.attrs[i];
        if (old === null) previewTrigger.node.removeAttribute(name);
        else previewTrigger.node.setAttribute(name, old);
      });
      previewTrigger = null;
    }
    window.WEBLINGO_PRESET = event.data.preset;
    var preset = window.WEBLINGO_PRESET;
    var settings = preset.config.widget;
    var available = translations && translations.config.languages.length > 1;
    if (available) {
      preset.dictionaries = translations.dictionaries;
      preset.config.images = translations.config.images;
      preset.config.languages = translations.config.languages.map(function (lang, i) {
        return i === 0 ? preset.config.languages[0] : lang;
      });
    }
    var selector = settings.mode === "external" ? settings.externalSelector : settings.mode === "inline" ? settings.selector : "";
    var match = null;
    if (highlighted) {
      highlighted.node.style.outline = highlighted.outline;
      highlighted.node.style.outlineOffset = highlighted.offset;
      highlighted = null;
    }
    try { if (selector) match = document.querySelector(selector); } catch (err) {}
    if (!match && settings.mode === "external" && /^[a-zA-Z_][\w-]*$/.test(selector)) {
      match = document.getElementById(selector);
      if (match) selector = "#" + selector;
    }
    if (match) {
      var target = match;
      while (target && !target.getClientRects().length) target = target.parentElement;
      if (target) {
        highlighted = {node:target, outline:target.style.outline, offset:target.style.outlineOffset};
        target.style.outline = "3px solid #6366f1";
        target.style.outlineOffset = "3px";
      }
    }
    var external = settings.mode === "external";
    // The site's own dropdown script is deliberately absent. Anchor the
    // preview menu to its visible opener without changing the saved selector.
    if (external && match && available && !match.matches("select")) {
      var menu = match.matches('[role="menu"],[role="listbox"],[hidden]') ? match :
        match.querySelector('[role="menu"],[role="listbox"],ul[hidden]');
      var opener = menu && menu.id && Array.from(document.querySelectorAll("[aria-controls]")).find(function (el) {
        return el.getAttribute("aria-controls") === menu.id;
      });
      var group = menu ? menu.parentElement : match;
      if (!opener && group) opener = group.querySelector("button[aria-haspopup],button[aria-expanded],[data-bs-toggle=dropdown]");
      if (opener && opener.getClientRects().length && (!menu || !menu.getClientRects().length)) {
        previewTrigger = {node:opener, attrs:["aria-expanded","aria-haspopup","aria-busy"].map(function (name) {
          return opener.getAttribute(name);
        })};
        opener.setAttribute("data-weblingo-preview", "");
        settings.externalSelector = "[data-weblingo-preview]";
      }
    }
    if (!external || (match && available)) runWidget();
    parent.postMessage({type:"weblingo:match", found:!!match, selector:selector,
      external:external, hasTranslations:!!available}, "*");
  });
  // Selectors that already exist on this page, offered in the tool as
  // "use this selector". Only plain ids/classes (no escaping needed).
  function selectorCandidates() {
    var ident = /^[A-Za-z_][\w-]*$/;
    var langWord = /lang|language|locale|translat|i18n|multilang|wpml|gtranslate|polylang|weglot|flag/i;
    var navWord = /^(nav|navbar|navigation|main-navigation|site-navigation|primary-menu|main-menu|menu|header|site-header|masthead|topbar|top-bar|footer|site-footer)$|nav|menu|header/i;
    var skip = { HTML: 1, BODY: 1, SCRIPT: 1, STYLE: 1, LINK: 1, META: 1, SVG: 1, PATH: 1, I: 1, IMG: 1, SOURCE: 1 };
    function visible(el) { return !!el.getClientRects().length || el.matches("select,[role=menu],[role=listbox],ul"); }
    function choices(el) { return el.matches("select") ? el.options.length : el.querySelectorAll("a,button,option,[role=menuitem],[role=option]").length; }
    function bestSelector(el, wordTest) {
      if (el.id && ident.test(el.id) && document.querySelectorAll("#" + el.id).length === 1) return { selector: "#" + el.id, kind: "id" };
      var classes = Array.prototype.slice.call(el.classList).filter(function (c) { return ident.test(c) && !/^(active|open|show|hidden|d-|col-|row$|container|wrapper$|fa|bi|icon)/i.test(c); });
      classes.sort(function (a, b) { return (wordTest.test(b) ? 1 : 0) - (wordTest.test(a) ? 1 : 0) || document.getElementsByClassName(a).length - document.getElementsByClassName(b).length; });
      if (classes.length) return { selector: "." + classes[0], kind: "class" };
      return null;
    }
    function collect(nodes, wordTest, describe, limit) {
      var out = [], seen = {};
      nodes.forEach(function (el) {
        if (out.length >= limit || skip[el.nodeName.toUpperCase()] || !visible(el)) return;
        var pick = bestSelector(el, wordTest);
        if (!pick || seen[pick.selector]) return;
        var why = describe(el);
        if (!why) return;
        seen[pick.selector] = true;
        var count = 0;
        try { count = document.querySelectorAll(pick.selector).length; } catch (e) { return; }
        out.push({ selector: pick.selector, kind: pick.kind, why: why, count: count, tag: el.nodeName.toLowerCase() });
      });
      return out;
    }
    var all = Array.prototype.slice.call(document.querySelectorAll("[id],[class]"));
    var external = collect(all.filter(function (el) {
      return langWord.test((el.id || "") + " " + (typeof el.className === "string" ? el.className : ""));
    }).concat(Array.prototype.slice.call(document.querySelectorAll("[hreflang],[data-lang],[data-language]")).map(function (el) {
      return el.parentElement && el.parentElement.parentElement && !el.parentElement.id && !el.parentElement.className ? el.parentElement.parentElement : el.parentElement;
    }).filter(Boolean)), langWord, function (el) {
      var n = choices(el);
      if (el.matches("select")) return "language dropdown with " + n + " options";
      if (n >= 2) return "menu with " + n + " choices";
      if (el.matches("button,a,[role=button]")) return "language button";
      return "";
    }, 6);
    var inline = collect(Array.prototype.slice.call(document.querySelectorAll("nav,header,footer,[role=navigation],[id],[class]")).filter(function (el) {
      return el.matches("nav,header,footer,[role=navigation]") || navWord.test((el.id || "") + " " + (typeof el.className === "string" ? el.className : ""));
    }), navWord, function (el) {
      if (el.querySelectorAll("a").length < 2 && !el.matches("header,footer")) return "";
      return el.matches("header") ? "page header" : el.matches("footer") ? "page footer" : "menu with " + el.querySelectorAll("a").length + " links";
    }, 6);
    return { external: external, inline: inline };
  }
  document.addEventListener("DOMContentLoaded", function () {
    var candidates = { external: [], inline: [] };
    try { if (!<?= json_encode($failed) ?>) candidates = selectorCandidates(); } catch (err) {}
    parent.postMessage({type:"weblingo:ready", site:<?= (int) $project['id'] ?>,
      failed:<?= json_encode($failed) ?>, switchers:<?= json_encode($switchers, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
      candidates: candidates, url: <?= json_encode($base, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>}, "*");
  });
})();
</script>
<?= $html ?>
