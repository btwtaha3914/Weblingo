<div class="center-page">
    <div class="card setup-card">
        <div class="brand brand-lg"><picture><source media="(prefers-color-scheme: dark)" srcset="<?= h(url('/assets/brand/logo-white.svg')) ?>"><img src="<?= h(url('/assets/brand/logo.svg')) ?>" alt="WebLingo" width="136" height="34"></picture><span>Setup</span></div>
        <?php if (!empty($done)): ?>
            <h1 class="h2">Setup complete</h1>
            <?php foreach ($notes as $note): ?>
                <p class="<?= strpos($note, 'Warning') === 0 ? 'alert alert-warn' : 'muted' ?>"><?= h($note) ?></p>
            <?php endforeach; ?>
            <?php if ($manual !== null): ?>
                <div class="code-box"><pre><?= h($manual) ?></pre></div>
            <?php else: ?>
                <p>The settings are saved. This page is now switched off; to change a setting later, edit <code>config.local.php</code> or delete it to run Setup again.</p>
                <a class="btn btn-primary" href="<?= h(url('/tool')) ?>">Open the tool</a>
            <?php endif; ?>
        <?php else: ?>
            <p class="muted">First-time setup. Enter the details below; they are tested and saved on this server. Nothing else needs to be edited.</p>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-error" role="alert"><?= h($error) ?></div>
            <?php endforeach; ?>
            <form method="post" action="<?= h(url('/setup')) ?>" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <h3>MySQL database <small class="muted">(cPanel → MySQL Databases)</small></h3>
                <div class="grid-2">
                    <label class="field"><span>Host</span><input type="text" name="DB_HOST" value="<?= h($values['DB_HOST']) ?>" required></label>
                    <label class="field"><span>Port</span><input type="text" name="DB_PORT" value="<?= h($values['DB_PORT']) ?>" required></label>
                    <label class="field"><span>Database name</span><input type="text" name="DB_NAME" value="<?= h($values['DB_NAME']) ?>" placeholder="cpaneluser_weblingo" required></label>
                    <label class="field"><span>Database user</span><input type="text" name="DB_USER" value="<?= h($values['DB_USER']) ?>" placeholder="cpaneluser_weblingo" required></label>
                    <label class="field span-2"><span>Database password</span><input type="password" name="DB_PASS" value=""></label>
                </div>
                <h3>Tool</h3>
                <div class="grid-2">
                    <label class="field"><span>Tool login</span><input type="text" name="TOOL_USERNAME" value="<?= h($values['TOOL_USERNAME']) ?>" required></label>
                    <label class="field"><span>Tool password <em>(staff use it to sign in, min. 8 characters)</em></span><input type="password" name="TOOL_PASSWORD" minlength="8" required></label>
                    <label class="field"><span>Tool address</span><input type="url" name="APP_URL" value="<?= h($values['APP_URL']) ?>"><small>Detected automatically. Leave empty if the address can change (test links).</small></label>
                </div>
                <h3>Translation server</h3>
                <div class="grid-2">
                    <label class="field"><span>LibreTranslate address</span><input type="url" name="LIBRETRANSLATE_URL" value="<?= h($values['LIBRETRANSLATE_URL']) ?>" required></label>
                    <label class="field"><span>API key <em>(optional)</em></span><input type="text" name="LIBRETRANSLATE_API_KEY" value="<?= h($values['LIBRETRANSLATE_API_KEY']) ?>"></label>
                </div>
                <button class="btn btn-primary btn-block" type="submit">Test and save</button>
            </form>
        <?php endif; ?>
    </div>
</div>
