<?php
$cta = Auth::toolUnlocked() ? array('/tool', 'Open the tool') : array('/login', 'Sign in to the tool');
$flag = function ($country) { return h(url('/assets/flags/' . $country . '.svg')); };
$shot = function ($name) { return h(url('/assets/site/' . $name)) . '?v=' . h((string) @filemtime(__DIR__ . '/../assets/site/' . $name)); };
$demoLanguages = array(
    array('en', 'gb', 'English'), array('es', 'es', 'Español'), array('fr', 'fr', 'Français'),
    array('ur', 'pk', 'اردو'), array('ar', 'sa', 'العربية'),
);
?>
<section class="hero">
    <div class="wrap hero-in">
        <div class="hero-copy">
            <h1>Your website, in the languages your visitors read</h1>
            <p class="lead">WebLingo scans your pages, translates them into the languages you choose, and puts a language button on your site.</p>
            <div class="buttons">
                <a class="button button-teal button-lg" href="<?= h(url($cta[0])) ?>"><?= h($cta[1]) ?></a>
                <a class="button button-line button-lg" href="<?= h(url('/guide')) ?>">Read the guide</a>
            </div>
        </div>

        <div class="demo" id="demo">
            <div class="demo-bar" aria-hidden="true"><span></span><span></span><span></span></div>
            <div class="demo-stage">
                <div class="demo-page" id="demoPage" lang="en" dir="ltr" aria-live="polite">
                    <p class="demo-nav"><b data-t="brand">Harbour Bakery</b><span data-t="menu">Menu</span><span data-t="visit">Visit us</span></p>
                    <p class="demo-title" data-t="title">Fresh bread, every morning</p>
                    <p data-t="body">We bake at five and open at seven. Come early for the warm loaves.</p>
                    <span class="demo-cta" data-t="cta">Order for tomorrow</span>
                </div>
                <div class="demo-langs" role="group" aria-label="Change the language of the sample page">
                    <?php foreach ($demoLanguages as $l): ?>
                        <button type="button" data-lang="<?= $l[0] ?>" aria-pressed="<?= $l[0] === 'en' ? 'true' : 'false' ?>">
                            <img src="<?= $flag($l[1]) ?>" alt="" width="22" height="16"><span lang="<?= $l[0] ?>"><?= h($l[2]) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <p class="demo-note">A sample page. Choose a language to translate it.</p>
        </div>
    </div>
</section>

<section class="band" id="how">
    <div class="wrap">
        <h2>From one language to many in three steps</h2>
        <ol class="flow">
            <li>
                <h3>Add your website</h3>
                <p>Enter the address and choose from <?= (int) $languageCount ?> languages. WebLingo can take the whole site, or only one section of it.</p>
            </li>
            <li>
                <h3>Translate and place the button</h3>
                <p>WebLingo reads your pages and translates the text. Drag the language button to where you want it on a preview of your site.</p>
            </li>
            <li>
                <h3>Paste one line of code</h3>
                <p>It goes in your site's header, or in WordPress. Later changes to translations and the button appear on their own.</p>
            </li>
        </ol>
        <div class="snippet">
            <p>The line you paste looks like this. The tool fills in your own address and key.</p>
            <pre><code>&lt;script src="<?= h($toolBase) ?>/widget.js" data-project-key="your-key" defer&gt;&lt;/script&gt;</code></pre>
        </div>
    </div>
</section>

<section class="band band-pale">
    <div class="wrap split">
        <figure class="shot">
            <img src="<?= $shot('step-button.webp') ?>" alt="The button position step in WebLingo, with the settings next to a preview of the website" width="1280" height="860" loading="lazy">
        </figure>
        <div>
            <h2>It fits the site you already have</h2>
            <dl class="points">
                <dt>Right-to-left languages</dt>
                <dd>Arabic, Urdu, Hebrew and Persian switch the reading direction of the page.</dd>
                <dt>Your own language menu</dt>
                <dd>If your site already has a switcher, WebLingo can work through it and add no second button.</dd>
                <dt>Pages behind a sign-in</dt>
                <dd>Give WebLingo a test account and it scans your customer portal too.</dd>
                <dt>Text inside banners</dt>
                <dd>Words in images can be read and translated, or replaced with an image you designed.</dd>
                <dt>The last word is yours</dt>
                <dd>Edit any translation in the tool. The change is live right away.</dd>
            </dl>
        </div>
    </div>
</section>

<section class="band" id="questions">
    <div class="wrap narrow">
        <h2>Questions</h2>
        <details open><summary>How do I get a login?</summary>
            <p>Ask the person who runs WebLingo for you. They give you the login and password to use on the sign-in page.<?php if (CONTACT_EMAIL !== ''): ?> You can also write to <a href="mailto:<?= h(CONTACT_EMAIL) ?>"><?= h(CONTACT_EMAIL) ?></a>.<?php endif; ?></p></details>
        <details><summary>Can I try it before I change my website?</summary>
            <p>Yes. The tool gives you a test script for your browser's console. Only your own tab changes, and a reload undoes it. <a href="<?= h(url('/guide')) ?>#test">See how the test works</a>.</p></details>
        <details><summary>Does it work with WordPress?</summary>
            <p>Yes. Paste the line into the header with the free WPCode plugin, or add it to your child theme. The tool shows both ways.</p></details>
        <details><summary>What happens when I publish a new page?</summary>
            <p>The first visitor who opens it in another language triggers the translation. WebLingo saves the result for everyone after that, up to a daily limit per website.</p></details>
        <details><summary>Do I have to update my site after editing a translation?</summary>
            <p>Not with the header line: it always loads the latest version. If you use the standalone file instead, download it again and replace the old one.</p></details>
        <details><summary>How good are the translations?</summary>
            <p>They are machine translations. Read the important pages, such as prices, terms and contact details, and correct them in the Review step.</p></details>
    </div>
</section>

<section class="closing">
    <div class="wrap closing-in">
        <h2>Ready to translate your first page?</h2>
        <div class="buttons">
            <a class="button button-teal button-lg" href="<?= h(url($cta[0])) ?>"><?= h($cta[1]) ?></a>
            <a class="button button-line button-lg" href="<?= h(url('/guide')) ?>">Read the guide</a>
        </div>
    </div>
</section>
