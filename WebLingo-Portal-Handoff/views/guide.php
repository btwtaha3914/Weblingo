<?php
$shot = function ($name) { return h(url('/assets/site/' . $name)) . '?v=' . h((string) @filemtime(__DIR__ . '/../assets/site/' . $name)); };
$cta = Auth::toolUnlocked() ? array('/tool', 'Open the tool') : array('/login', 'Sign in to the tool');
?>
<div class="wrap guide">
    <aside class="toc">
        <nav aria-label="On this page">
            <a href="#before">Before you start</a>
            <ol>
                <li><a href="#website">Add the website</a></li>
                <li><a href="#languages">Choose languages</a></li>
                <li><a href="#translate">Translate</a></li>
                <li><a href="#button">Place the button</a></li>
                <li><a href="#test">Test and install</a></li>
                <li><a href="#review">Review</a></li>
            </ol>
            <a href="#portal">Pages behind a sign-in</a>
            <a href="#problems">If something goes wrong</a>
        </nav>
    </aside>

    <article class="guide-body">
        <h1>How to translate a website with WebLingo</h1>
        <p class="lead">The tool takes you through six steps, in the same order as this page. The sixth is optional.</p>

        <section id="before">
            <h2>Before you start</h2>
            <ul>
                <li>Your WebLingo login and password.</li>
                <li>The address of the website, for example <code>https://www.example.com</code>.</li>
                <li>A way to edit the site's header: access to its files, or to WordPress as an administrator. You only need this for step 5.</li>
                <li>Desktop Chrome, if you can. WebLingo then also uses the translator built into Chrome. Other browsers work too.</li>
            </ul>
            <p><a class="button button-navy" href="<?= h(url($cta[0])) ?>"><?= h($cta[1]) ?></a></p>
        </section>

        <section id="website" class="step">
            <h2>Add the website</h2>
            <ol>
                <li>On the tool's home screen, click <b>Translate a new website</b>.</li>
                <li>Enter the <b>Website address</b>.</li>
                <li>Set <b>Pages to scan</b>. The limit is <?= (int) MAX_PAGES_PER_SITE ?>, and more pages take longer.</li>
                <li>Click <b>Next: choose languages</b>.</li>
            </ol>
            <p>If the address points inside a website, such as <code>example.com/portal/</code>, the tool asks what to translate:</p>
            <ul>
                <li><b>Only this link and its related pages</b> stays in that folder.</li>
                <li><b>The whole website</b> scans every page it finds, up to the limit.</li>
            </ul>
            <img src="<?= $shot('step-website.webp') ?>" alt="Step 1 in the tool: website address, name and pages to scan" width="1280" height="860" loading="lazy">
        </section>

        <section id="languages" class="step">
            <h2>Choose languages</h2>
            <p>Tick as many languages as you need, then click <b>Next: translate</b>. You can come back and add more later; what is already translated stays.</p>
            <img src="<?= $shot('step-languages.webp') ?>" alt="Step 2 in the tool: the list of languages" width="1280" height="860" loading="lazy">
        </section>

        <section id="translate" class="step">
            <h2>Translate</h2>
            <ol>
                <li>Leave <b>Translation engine</b> as it is, unless you were told to change it.</li>
                <li>Keep <b>Read and translate text inside images</b> ticked if your banners contain words.</li>
                <li>Click <b>Start translation</b>.</li>
            </ol>
            <p>Keep the tool's tab open until it finishes. You can work in other tabs; the tab title shows the progress. When the card says <b>This website is translated</b>, go on to the button.</p>
        </section>

        <section id="button" class="step">
            <h2>Place the button</h2>
            <p>Choose where visitors change the language. The preview shows your own site, and changes save by themselves.</p>
            <dl class="points">
                <dt>Floating on screen</dt>
                <dd>The button stays in a corner or at an edge. Drag it in the preview, or type the distance in pixels. Phones can have their own position.</dd>
                <dt>Inside a page element</dt>
                <dd>The button sits in your menu, header or footer. Click <b>Use this selector</b> next to one of the places the tool found.</dd>
                <dt>Use the site's own switcher</dt>
                <dd>For sites that already have a language menu. No WebLingo button is added.</dd>
            </dl>
            <img src="<?= $shot('step-button.webp') ?>" alt="Step 4 in the tool: button settings next to the website preview" width="1280" height="860" loading="lazy">
        </section>

        <section id="test" class="step">
            <h2>Test and install</h2>
            <h3>Test first</h3>
            <p>This changes only your own browser tab. A reload undoes it.</p>
            <ol>
                <li>Click <b>Copy console test script</b>.</li>
                <li>Open your website in Chrome, Edge or Firefox. Press <kbd>F12</kbd> and open <b>Console</b>.</li>
                <li>Paste the script and press <kbd>Enter</kbd>. Chrome may ask you to type <code>allow pasting</code> first.</li>
                <li>A button with a yellow <b>TEST</b> label appears. Switch languages and look through a few pages.</li>
            </ol>
            <h3>Then install, one of three ways</h3>
            <dl class="points">
                <dt>HTML header</dt>
                <dd>Copy the line and paste it before <code>&lt;/head&gt;</code> in the template that all pages share.</dd>
                <dt>WordPress</dt>
                <dd>Install the free <b>WPCode</b> plugin. Open <b>Code Snippets</b>, then <b>Header &amp; Footer</b>, paste the line into <b>Header</b> and save.</dd>
                <dt>Standalone file</dt>
                <dd>Download the file, upload it to your site and add the line the tool shows. Download it again after every change to translations or button settings.</dd>
            </dl>
            <p>Finish with <b>Check the installation</b>: enter a page address and click <b>Check</b>.</p>
            <img src="<?= $shot('step-install.webp') ?>" alt="Step 5 in the tool: the test script and the install options" width="1280" height="860" loading="lazy">
        </section>

        <section id="review" class="step">
            <h2>Review</h2>
            <p>Read the pages that matter most, such as prices, terms and contact details. Choose a language, search for a text and correct it. Edits are live right away.</p>
            <p>Some texts contain markers like <code>&lt;g1&gt;…&lt;/g1&gt;</code>. They stand for links and bold words, so keep them. When you are happy, click <b>Mark as done</b>.</p>
        </section>

        <section id="portal">
            <h2>Pages behind a sign-in</h2>
            <p>WebLingo can also scan a customer portal. Ask the website's owner for a test account; don't use a real customer's.</p>
            <ol>
                <li>Add the portal's address as the website, for example <code>https://example.com/portal/</code>.</li>
                <li>In <b>Translate</b>, open <b>Pages behind a login?</b></li>
                <li>Enter the test account's email and password, then click <b>Sign in and check</b>.</li>
                <li>When it says <b>Signed in</b>, click <b>Start translation</b>.</li>
            </ol>
            <p>The password is used once to sign in and is not saved. If the portal asks for a code, a captcha, or a Google or Microsoft account, use <b>Paste a session cookie</b> in the same place.</p>
        </section>

        <section id="problems">
            <h2>If something goes wrong</h2>
            <dl class="points">
                <dt>The tool says the translation engine is offline</dt>
                <dd>The translation server can't be reached. Tell the person who runs WebLingo. Saved translations keep working on your site.</dd>
                <dt>The button doesn't appear on the site</dt>
                <dd>Use <b>Check the installation</b> in step 5. Then clear your site's cache, including any WordPress cache plugin, and reload.</dd>
                <dt>Some text is still in the original language</dt>
                <dd>Run <b>Translate</b> again with a higher number of pages. For text in pictures, open <b>Text in images</b> in Review.</dd>
                <dt>The portal refused the sign-in</dt>
                <dd>Try the same email and password on the portal itself, in a private window. If they fail there too, ask for a new test account.</dd>
            </dl>
        </section>
    </article>
</div>
