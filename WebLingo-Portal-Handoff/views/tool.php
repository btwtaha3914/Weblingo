<?php
$positions = array(
    'top-left' => 'Top left', 'top-center' => 'Top center', 'top-right' => 'Top right',
    'middle-left' => 'Middle left', '' => '', 'middle-right' => 'Middle right',
    'bottom-left' => 'Bottom left', 'bottom-center' => 'Bottom center', 'bottom-right' => 'Bottom right',
);
?>
<div class="app" id="app">
    <aside class="sidebar" aria-label="Websites">
        <a class="brand" href="<?= h(url('/')) ?>" title="WebLingo website"><picture><source media="(prefers-color-scheme: dark)" srcset="<?= h(url('/assets/brand/logo-white.svg')) ?>"><img src="<?= h(url('/assets/brand/logo.svg')) ?>" alt="WebLingo" width="136" height="34"></picture></a>
        <button class="btn btn-primary btn-block" type="button" id="newSite">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            New website
        </button>
        <label class="search">
            <span class="sr-only">Search websites</span>
            <input type="search" id="siteSearch" placeholder="Search websites…" autocomplete="off">
        </label>
        <button class="btn btn-ghost" type="button" id="toggleSites" aria-controls="homeView">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/></svg>
            <span id="toggleSitesLabel">Home</span>
        </button>
        <div class="sidebar-foot">
            <div class="status" id="engineStatus"><span class="dot"></span><span>Checking engine…</span></div>
            <a class="link-muted" href="<?= h(url('/guide')) ?>" target="_blank" rel="noopener">Guide</a>
            <a class="link-muted" href="<?= h(url('/logout')) ?>">Sign out</a>
        </div>
    </aside>

    <main class="main">
        <?php if (!empty($dbError)): ?>
            <div class="alert alert-error" role="alert"><strong>Database not ready.</strong> <?= h($dbError) ?></div>
        <?php endif; ?>

        <!-- Home: every saved website as a card -->
        <section class="home" id="homeView" hidden aria-labelledby="homeTitle">
            <div class="home-head">
                <div>
                    <h1 id="homeTitle">Your websites</h1>
                    <p class="muted" id="homeStats">Loading…</p>
                </div>
                <button class="btn btn-primary" type="button" id="homeNew">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    Translate a new website
                </button>
            </div>
            <ul class="site-list" id="siteList" aria-live="polite" aria-label="Saved websites"></ul>
        </section>

        <div id="workspace">
        <header class="topbar">
            <div>
                <h1 id="siteTitle">New website</h1>
                <p class="muted" id="siteSubtitle">Enter a website, choose languages, translate, place the button, test, install.</p>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-ghost btn-sm hidden" id="openSite" target="_blank" rel="noopener">Open website ↗</a>
                <button class="btn btn-ghost btn-sm btn-danger hidden" type="button" id="deleteSite">Delete</button>
            </div>
        </header>

        <nav class="steps" aria-label="Steps" id="steps">
            <button type="button" data-step="site"><b>1</b>Website</button>
            <button type="button" data-step="languages"><b>2</b>Languages</button>
            <button type="button" data-step="translate"><b>3</b>Translate</button>
            <button type="button" data-step="button"><b>4</b>Button position</button>
            <button type="button" data-step="install"><b>5</b>Test &amp; install</button>
            <button type="button" data-step="review" hidden><b>6</b>Review (optional)</button>
        </nav>

        <!-- 1. Website -->
        <section class="panel" data-panel="site">
            <div class="card">
                <h2>Which website do you want to translate?</h2>
                <div class="grid-2">
                    <label class="field span-2">
                        <span>Website address</span>
                        <input type="url" id="siteUrl" placeholder="https://www.example.com" autocomplete="url" required>
                        <small>A different address starts a separate project. Your saved websites stay available above.</small>
                    </label>
                    <fieldset class="scope-ask span-2" id="scopeAsk" hidden>
                    <legend>This is a link inside a website. What do you want to translate?</legend>
                    <label class="scope-option"><input type="radio" name="scope" value="section"><span><b>Only this link and its related pages</b><small data-scope="section"></small></span></label>
                    <label class="scope-option"><input type="radio" name="scope" value="site"><span><b>The whole website</b><small data-scope="site"></small></span></label>
                </fieldset>
                    <label class="field">
                        <span>Name <em>(optional)</em></span>
                        <input type="text" id="siteName" placeholder="Example Ltd" maxlength="120">
                    </label>
                    <label class="field">
                        <span>Pages to scan</span>
                        <input type="number" id="maxPages" min="1" max="<?= (int) MAX_PAGES_PER_SITE ?>" value="<?= min(15, (int) MAX_PAGES_PER_SITE) ?>">
                        <small>Up to <?= (int) MAX_PAGES_PER_SITE ?>. More pages take longer.</small>
                    </label>
                    <label class="field span-2">
                        <span>Allowed domains <em>(optional)</em></span>
                        <input type="text" id="siteDomains" placeholder="example.com, shop.example.com">
                        <small>The header script only works on these domains (subdomains included). The website's own domain is added automatically.</small>
                    </label>
                </div>
                <div class="actions">
                    <button class="btn btn-primary" type="button" id="saveSite">Next: choose languages →</button>
                </div>
            </div>
        </section>

        <!-- 2. Languages -->
        <section class="panel" data-panel="languages" hidden>
            <div class="card">
                <div class="card-head">
                    <div>
                        <h2>Translate into which languages?</h2>
                        <p class="muted">Pick as many as you need. <span id="langCount">0 selected</span></p>
                    </div>
                    <div class="row">
                        <input type="search" id="langSearch" placeholder="Search languages…" class="input-sm">
                        <button class="btn btn-ghost btn-sm" type="button" id="langClear">Clear</button>
                    </div>
                </div>
                <div class="chips" id="popularLangs" aria-label="Popular languages"></div>
                <div class="lang-grid" id="langGrid" role="group" aria-label="Languages"></div>
                <div class="actions">
                    <button class="btn btn-ghost" type="button" data-goto="site">← Back</button>
                    <button class="btn btn-primary" type="button" id="saveLanguages">Next: translate →</button>
                </div>
            </div>
        </section>

        <!-- 3. Translate -->
        <section class="panel" data-panel="translate" hidden>
            <div class="card">
                <div class="card-head">
                    <div>
                        <h2>Scan the website and translate</h2>
                        <p class="muted" id="translateSummary"></p>
                    </div>
                    <div class="row">
                        <button class="btn btn-primary" type="button" id="startTranslate">Start translation</button>
                        <button class="btn btn-ghost hidden" type="button" id="stopTranslate">Stop</button>
                    </div>
                </div>
                <div class="alert alert-warn hidden" id="switcherWarning" role="status"></div>
                <fieldset class="scope-ask" id="scopeAsk2" hidden>
                    <legend>This is a link inside a website. What do you want to translate?</legend>
                    <label class="scope-option"><input type="radio" name="scope2" value="section"><span><b>Only this link and its related pages</b><small data-scope="section"></small></span></label>
                    <label class="scope-option"><input type="radio" name="scope2" value="site"><span><b>The whole website</b><small data-scope="site"></small></span></label>
                </fieldset>
                <details class="portal-login" id="portalLogin">
                    <summary>
                        <span class="pl-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
                        <span><b>Pages behind a login?</b> Sign in with a test account and scan them</span>
                        <span class="pl-badge" id="plBadge"></span>
                    </summary>
                    <div class="pl-body">
                        <p class="muted small">WebLingo signs in to the portal on the server with a <b>test (dummy) account</b>, reads the portal pages the account can open, and translates that text like any other page. The password is used once to sign in and is <b>never saved</b>. The session is kept only in this browser session. Use a test account made for this, not a real customer's account.</p>
                        <div class="alert alert-warn hidden" id="plDeviceNote" role="status">“Login-required portal — translate in the signed-in browser” is on. Turn it off below to scan the portal with a test account instead.</div>
                        <div class="grid-2">
                            <label class="field span-2">
                                <span>Sign-in page address <em>(optional)</em></span>
                                <input type="url" id="plUrl" placeholder="https://www.example.com/login" autocomplete="off" spellcheck="false">
                                <small>Leave empty to start from the website address: most portals send you to their sign-in page.</small>
                            </label>
                            <label class="field">
                                <span>Test email or username</span>
                                <input type="text" id="plUser" placeholder="test@example.com" autocomplete="off" spellcheck="false">
                            </label>
                            <label class="field">
                                <span>Test password</span>
                                <input type="password" id="plPass" autocomplete="new-password">
                            </label>
                        </div>
                        <div class="row">
                            <button class="btn btn-primary" type="button" id="plLogin">Sign in and check</button>
                            <button class="btn btn-ghost hidden" type="button" id="plLogout">Forget session</button>
                        </div>
                        <div class="pl-status" id="plStatus" role="status" aria-live="polite"></div>
                        <details class="pl-cookie">
                            <summary>Sign-in needs a code, captcha, or Google/Microsoft? Paste a session cookie</summary>
                            <ol class="howto small">
                                <li>Sign in to the portal in Chrome with the test account.</li>
                                <li>Press <kbd>F12</kbd> → <b>Network</b>, reload, click the first request, and under <b>Request Headers</b> copy the value of <code>cookie</code>.</li>
                                <li>Paste it here and click <b>Use this session</b>.</li>
                            </ol>
                            <textarea id="plCookie" rows="2" placeholder="sessionid=…; csrftoken=…" spellcheck="false"></textarea>
                            <button class="btn btn-ghost btn-sm" type="button" id="plUseCookie">Use this session</button>
                        </details>
                    </div>
                </details>
                <div class="field">
                    <label class="check-row"><input type="checkbox" id="onDeviceOnly"> Login-required portal — translate in the signed-in browser</label>
                    <small id="portalHelp">Uses Chrome’s on-device translation. Open Test &amp; install after saving. Leave the crawler for public pages.</small>
                </div>
                <div class="eta-box" id="etaBox" hidden>
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9 2h6"/></svg>
                    <div>
                        <strong id="etaTitle"></strong>
                        <p class="muted small" id="etaText"></p>
                    </div>
                </div>
                <div class="translation-timer" id="translationTimer" hidden>
                    <div class="tt-row">
                        <strong id="translationPhase" role="status"></strong>
                        <span id="translationElapsed"></span>
                        <span id="translationEstimate"></span>
                    </div>
                    <div class="overall">
                        <span class="bar"><i id="overallBar" style="width:0%"></i></span>
                        <b id="overallPct">0%</b>
                    </div>
                    <small class="muted">You can switch to other work: this tab's title shows the progress<span id="notifyHint">, and you get a notification when it finishes</span>.</small>
                </div>
                <div class="done-card" id="translateDone" hidden>
                    <div class="done-tick" aria-hidden="true">
                        <svg viewBox="0 0 52 52" width="56" height="56"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-16"/></svg>
                    </div>
                    <div class="done-body">
                        <h3 id="doneTitle">This website is translated</h3>
                        <p class="muted" id="doneText"></p>
                        <div class="row">
                            <button class="btn btn-primary" type="button" data-goto="button">Next: button position →</button>
                            <button class="btn btn-ghost" type="button" data-goto="review">Review translations (optional)</button>
                            <button class="btn btn-ghost" type="button" data-mark-done>✓ Mark as done</button>
                        </div>
                    </div>
                </div>
                <div class="engine-row">
                    <label class="field">
                        <span>Translation engine</span>
                        <select id="engineChoice">
                            <option value="chrome">Chrome built-in translator first, then LibreTranslate</option>
                            <option value="libre">LibreTranslate only</option>
                        </select>
                        <small id="engineNote"></small>
                    </label>
                    <label class="check-row"><input type="checkbox" id="readImages" checked> Read and translate text inside images</label>
                </div>
                <div class="progress-block">
                    <h3>Pages <span class="muted" id="pagesCount"></span></h3>
                    <ul class="page-list" id="pageList"><li class="muted">Not scanned yet.</li></ul>
                </div>
                <div class="progress-block hidden" id="imageBlock">
                    <h3>Images <span class="muted" id="imageCount"></span></h3>
                    <div class="lp" id="imageProgress"><span>Reading text in images</span><span class="bar"><i style="width:0%"></i></span><span class="num">0 / 0</span></div>
                </div>
                <div class="progress-block">
                    <h3>Languages</h3>
                    <div id="langProgress" class="lang-progress"></div>
                </div>
                <details class="log">
                    <summary>Activity log</summary>
                    <pre id="log" aria-live="polite"></pre>
                </details>
                <div class="actions">
                    <button class="btn btn-ghost" type="button" data-goto="languages">← Back</button>
                    <button class="btn btn-primary" type="button" data-goto="button">Next: button position →</button>
                </div>
            </div>
        </section>

        <!-- 4. Button position -->
        <section class="panel" data-panel="button" hidden>
            <div class="button-layout">
                <div class="card controls">
                    <h2>Where should the language button go?</h2>
                    <p class="muted">Drag the button in the preview, or set it here. Changes are saved automatically and go live without editing the website again.</p>

                    <div class="field">
                        <span>Placement</span>
                        <div class="segmented" role="radiogroup" id="modeGroup">
                            <label><input type="radio" name="mode" value="floating" checked><span>Floating on screen</span></label>
                            <label><input type="radio" name="mode" value="inline"><span>Inside a page element</span></label>
                            <label><input type="radio" name="mode" value="external"><span>Use the site's own switcher</span></label>
                        </div>
                    </div>
                    <div class="alert alert-warn hidden" id="switcherWarning2" role="status"></div>

                    <div id="floatingControls">
                        <div class="field">
                            <span>Screen position</span>
                            <div class="pos-grid" id="posGrid" role="radiogroup" aria-label="Screen position">
                                <?php foreach ($positions as $value => $label): ?>
                                    <?php if ($value === ''): ?>
                                        <span class="pos-cell pos-empty" aria-hidden="true"></span>
                                    <?php else: ?>
                                        <label class="pos-cell" title="<?= h($label) ?>">
                                            <input type="radio" name="position" value="<?= h($value) ?>">
                                            <span class="sr-only"><?= h($label) ?></span>
                                        </label>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="field">
                            <span>Distance from the edge <em>(type any number of pixels)</em></span>
                        </div>
                        <div class="grid-2 distance-grid">
                            <div class="field distance" id="offsetXField">
                                <label for="offsetX" id="offsetXLabel">From the right edge</label>
                                <span class="px-input"><input type="number" id="offsetX" min="0" max="2000" step="1" value="20" inputmode="numeric"><em>px</em></span>
                                <input type="range" id="offsetXSlider" min="0" max="400" step="1" value="20" aria-label="Adjust horizontal distance">
                                <span class="quick" data-axis="offsetX"><button type="button" data-px="0">0</button><button type="button" data-px="10">10</button><button type="button" data-px="20">20</button><button type="button" data-px="40">40</button><button type="button" data-px="80">80</button></span>
                                <small id="offsetXNote" hidden>Centred: this distance is not used.</small>
                            </div>
                            <div class="field distance" id="offsetYField">
                                <label for="offsetY" id="offsetYLabel">From the bottom edge</label>
                                <span class="px-input"><input type="number" id="offsetY" min="0" max="2000" step="1" value="20" inputmode="numeric"><em>px</em></span>
                                <input type="range" id="offsetYSlider" min="0" max="400" step="1" value="20" aria-label="Adjust vertical distance">
                                <span class="quick" data-axis="offsetY"><button type="button" data-px="0">0</button><button type="button" data-px="10">10</button><button type="button" data-px="20">20</button><button type="button" data-px="40">40</button><button type="button" data-px="80">80</button></span>
                                <small id="offsetYNote" hidden>Centred: this distance is not used.</small>
                            </div>
                        </div>
                        <p class="muted small">Values from 0 to 2,000 px are allowed. The slider covers 0–400 px; type a larger number in the box.</p>
                        <label class="field">
                            <span>On phones</span>
                            <select id="mobilePosition">
                                <option value="">Same as desktop</option>
                                <?php foreach ($positions as $value => $label): ?>
                                    <?php if ($value !== ''): ?><option value="<?= h($value) ?>"><?= h($label) ?></option><?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>

                    <div id="inlineControls" hidden>
                        <div class="suggest" id="inlineSuggest" hidden></div>
                        <label class="field">
                            <span>Page element (CSS selector) <span class="sel-status" id="selectorStatus" aria-live="polite"></span></span>
                            <input type="text" id="selector" placeholder="#weblingo-switcher" spellcheck="false" autocomplete="off">
                            <small>Where in the site's template the button goes, e.g. the menu bar. Easiest: paste <code>&lt;div id="weblingo-switcher"&gt;&lt;/div&gt;</code> where you want it and keep <code>#weblingo-switcher</code>.</small>
                        </label>
                        <div class="chips" id="selectorChips">
                            <button type="button" class="chip" data-selector="#weblingo-switcher">#weblingo-switcher</button>
                            <button type="button" class="chip" data-selector="header nav">header nav</button>
                            <button type="button" class="chip" data-selector="header">header</button>
                            <button type="button" class="chip" data-selector=".main-navigation">.main-navigation (WordPress)</button>
                            <button type="button" class="chip" data-selector="footer">footer</button>
                        </div>
                        <label class="field">
                            <span>Put the button</span>
                            <select id="insert">
                                <option value="append">Inside, at the end</option>
                                <option value="prepend">Inside, at the start</option>
                                <option value="before">Before the element</option>
                                <option value="after">After the element</option>
                            </select>
                        </label>
                    </div>

                    <div id="externalControls" hidden>
                        <div class="suggest" id="extSuggest" hidden></div>
                        <label class="field">
                            <span>The site's language switcher (CSS selector) <span class="sel-status" id="externalStatus" aria-live="polite"></span></span>
                            <input type="text" id="externalSelector" placeholder=".gtranslate_wrapper" spellcheck="false" autocomplete="off">
                            <small>For an ID include the #, for example <code>#langMenu</code>. For a class use a dot, for example <code>.lang-menu</code>.</small>
                            <small>Have just a flag button? Add <code>data-weblingo-trigger</code> to the existing button and enter <code>[data-weblingo-trigger]</code> above. WebLingo opens the language menu when clicked. For an existing dropdown, enter the selector for its list of choices instead.</small>
                            <small>No WebLingo button is added. When a visitor uses the website's own language menu, WebLingo translates the page. Each item is matched to a language by its link (<code>/es/</code>, <code>?lang=es</code>), its <code>hreflang</code>/<code>lang</code>/<code>value</code>, or its text ("Español"). For full control, add <code>data-weblingo-lang="es"</code> to the site's buttons.</small>
                        </label>
                        <div class="chips" id="detectedChips"></div>
                    </div>

                    <hr>
                    <div class="grid-2">
                        <div class="field">
                            <span>Button style</span>
                            <div class="segmented small" role="radiogroup">
                                <label><input type="radio" name="style" value="pill" checked><span>Flag + name</span></label>
                                <label><input type="radio" name="style" value="compact"><span>Code</span></label>
                                <label><input type="radio" name="style" value="icon"><span>Icon</span></label>
                            </div>
                        </div>
                        <div class="field">
                            <span>Theme</span>
                            <div class="segmented small" role="radiogroup">
                                <label><input type="radio" name="theme" value="auto" checked><span>Auto</span></label>
                                <label><input type="radio" name="theme" value="light"><span>Light</span></label>
                                <label><input type="radio" name="theme" value="dark"><span>Dark</span></label>
                            </div>
                        </div>
                        <label class="field">
                            <span>Accent colour</span>
                            <span class="color-row"><input type="color" id="accent" value="#2563eb"><input type="text" id="accentText" value="#2563eb" maxlength="7" spellcheck="false"></span>
                        </label>
                        <label class="field">
                            <span>English flag</span>
                            <select id="englishFlag"><option value="gb">United Kingdom</option><option value="us">United States</option></select>
                        </label>
                        <label class="field">
                            <span>Start in language</span>
                            <select id="defaultLanguage"><option value="">Original (English)</option></select>
                        </label>
                    </div>
                    <p class="save-state" id="saveState" aria-live="polite"></p>
                </div>

                <div class="card preview-card">
                    <div class="card-head">
                        <h3>Website preview</h3>
                        <button class="btn btn-ghost btn-sm" type="button" id="refreshPreview">Reload</button>
                        <div class="segmented small" role="radiogroup" aria-label="Preview device">
                            <label><input type="radio" name="device" value="desktop" checked><span>Desktop</span></label>
                            <label><input type="radio" name="device" value="mobile"><span>Phone</span></label>
                        </div>
                    </div>
                    <div class="preview-url" title="The website shown in the preview">
                        <svg class="lock" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                        <a id="previewUrl" target="_blank" rel="noopener"></a>
                        <span class="device-label" id="deviceLabel">Desktop view</span>
                    </div>
                    <div class="preview-stage" id="previewStage">
                        <iframe id="preview" title="Button position preview" sandbox="allow-scripts" referrerpolicy="no-referrer"></iframe>
                    </div>
                    <p class="muted small" id="previewNote" role="status"></p>
                </div>
            </div>
            <div class="actions">
                <button class="btn btn-ghost" type="button" data-goto="translate">← Back</button>
                <button class="btn btn-primary" type="button" data-goto="install">Next: test &amp; install →</button>
            </div>
        </section>

        <!-- 5. Test & install -->
        <section class="panel" data-panel="install" hidden>
            <div class="card">
                <div class="card-head">
                    <div>
                        <span class="badge badge-amber">Step A</span>
                        <h2>Test on the live website first (browser console)</h2>
                        <p class="muted">Nothing is installed. Only your browser tab changes, and a reload undoes it.</p>
                    </div>
                    <button class="btn btn-primary" type="button" id="copyConsole">Copy console test script</button>
                </div>
                <ol class="howto">
                    <li>Open <a id="consoleSiteLink" target="_blank" rel="noopener">the website</a> in Chrome, Edge or Firefox.</li>
                    <li>Press <kbd>F12</kbd> (Mac: <kbd>⌥</kbd><kbd>⌘</kbd><kbd>I</kbd>) and open the <b>Console</b> tab.</li>
                    <li>Paste the script and press <kbd>Enter</kbd>. Chrome may ask you to type <code>allow pasting</code> first.</li>
                    <li>The button appears with a yellow <b>TEST</b> label. Switch languages and check the pages.</li>
                </ol>
                <p class="muted" id="portalTestHelp" hidden>Sign in to the portal in desktop Chrome, then paste the test script on each page you want to verify. To test navigation normally, install the standalone script in the shared portal template. Translation runs on the device.</p>
                <details>
                    <summary>Short version (loads the live script; may be blocked by some sites)</summary>
                    <div class="code-box"><pre id="consoleLoader"></pre><button class="btn btn-ghost btn-sm copy" type="button" data-copy="consoleLoader">Copy</button></div>
                </details>
            </div>

            <div class="card">
                <span class="badge badge-green">Step B</span>
                <h2>Install on the website</h2>
                <div class="tabs" role="tablist">
                    <button type="button" role="tab" aria-selected="true" data-tab="header">HTML header</button>
                    <button type="button" role="tab" aria-selected="false" data-tab="wordpress">WordPress</button>
                    <button type="button" role="tab" aria-selected="false" data-tab="standalone">Standalone file</button>
                </div>
                <div class="tab-panel" data-tabpanel="header">
                    <p>Paste this before <code>&lt;/head&gt;</code> on every page (or in the site's shared header template). Translations and button settings update automatically.</p>
                    <div class="code-box"><pre id="loaderCode"></pre><button class="btn btn-ghost btn-sm copy" type="button" data-copy="loaderCode">Copy</button></div>
                </div>
                <div class="tab-panel" data-tabpanel="wordpress" hidden>
                    <p><b>Easiest:</b> install the free <i>WPCode</i> (or <i>Insert Headers and Footers</i>) plugin → <i>Code Snippets → Header &amp; Footer</i> → paste the script tag from <b>HTML header</b> into <b>Header</b> → Save.</p>
                    <p><b>Or</b> add this to your child theme's <code>functions.php</code>:</p>
                    <div class="code-box"><pre id="wordpressCode"></pre><button class="btn btn-ghost btn-sm copy" type="button" data-copy="wordpressCode">Copy</button></div>
                    <p class="muted small">Using “Inside a page element”? In WordPress use the selector of your theme's menu (often <code>.main-navigation</code> or <code>#site-navigation</code>), or add a Custom HTML block with <code>&lt;div id="weblingo-switcher"&gt;&lt;/div&gt;</code>.</p>
                </div>
                <div class="tab-panel" data-tabpanel="standalone" hidden>
                    <p>Upload the downloaded file to the selected folder, then replace your old script tag with the one below.</p>
                    <label class="field"><span>JavaScript file location</span>
                        <select id="scriptFolder">
                            <option value="assets/">assets folder beside this page</option>
                            <option value="">Same folder as this page</option>
                            <option value="/">Website root</option>
                        </select>
                        <small id="scriptAddress"></small>
                    </label>
                    <div class="code-box"><pre id="standaloneTag">&lt;script src="/weblingo.js" defer&gt;&lt;/script&gt;</pre><button class="btn btn-ghost btn-sm copy" type="button" data-copy="standaloneTag">Copy</button></div>
                    <a class="btn btn-primary" id="downloadStandalone" href="#">Download standalone .js</a>
                    <p class="muted small">Download it again after changing translations or button settings.</p>
                </div>
            </div>

            <div class="card">
                <span class="badge">Step C</span>
                <h2>Check the installation</h2>
                <div class="row">
                    <input type="url" id="checkUrl" placeholder="https://www.example.com/" class="grow">
                    <button class="btn btn-ghost" type="button" id="checkInstall">Check</button>
                </div>
                <ul class="check-list" id="checkResult"></ul>
                <details>
                    <summary>Generated script history</summary>
                    <table class="table small" id="buildTable"><thead><tr><th>When (UTC)</th><th>Type</th><th>Languages</th><th>Size</th><th>Version</th></tr></thead><tbody></tbody></table>
                </details>
            </div>
            <div class="actions">
                <button class="btn btn-ghost" type="button" data-goto="button">← Back</button>
                <div class="row">
                    <button class="btn btn-ghost" type="button" data-goto="review">Review translations (optional)</button>
                    <button class="btn btn-primary" type="button" data-mark-done>✓ Mark as done</button>
                </div>
            </div>
        </section>

        <!-- 6. Review -->
        <section class="panel" data-panel="review" hidden>
            <div class="card">
                <div class="card-head">
                    <div>
                        <h2>Review and edit translations</h2>
                        <p class="muted">Edits are live right away. Keep <code>&lt;g1&gt;…&lt;/g1&gt;</code> markers: they stand for links and bold text.</p>
                    </div>
                    <div class="row">
                        <select id="reviewLang" class="input-sm"></select>
                        <input type="search" id="reviewSearch" placeholder="Search text…" class="input-sm">
                    </div>
                </div>
                <div id="reviewTable" class="review"></div>
            </div>
            <div class="card">
                <div class="card-head">
                    <div>
                        <h2>Text in images</h2>
                        <p class="muted">Text read from the website's images is translated and drawn over the image. For an important banner, upload a properly designed translated image instead: it replaces the image for that language. Logos are skipped unless you switch them on.</p>
                    </div>
                </div>
                <div id="imageList" class="image-list"></div>
            </div>
            <div class="actions">
                <button class="btn btn-ghost" type="button" data-goto="install">← Back to test &amp; install</button>
                <button class="btn btn-primary" type="button" data-mark-done>✓ Mark as done</button>
            </div>
        </section>
        </div>
    </main>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>
window.WEBLINGO_TOOL = <?= json_encode(array(
    'base' => APP_URL !== '' ? APP_URL : base_url(),
    'toolBase' => $toolBase,
    'csrf' => csrf_token(),
    'languages' => $languages,
    'maxPages' => MAX_PAGES_PER_SITE,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="<?= h(url('/assets/tool.js')) ?>?v=<?= h((string) @filemtime(__DIR__ . '/../assets/tool.js')) ?>" defer></script>
