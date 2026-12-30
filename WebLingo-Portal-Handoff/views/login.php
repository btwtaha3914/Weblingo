<section class="login">
    <div class="login-card">
        <h1>Sign in to WebLingo</h1>
        <?php if (TOOL_PASSWORD === ''): ?>
            <div class="notice notice-bad" role="alert">Sign-in is not set up yet. The person who runs this server needs to set <code>TOOL_USERNAME</code> and <code>TOOL_PASSWORD</code> in <code>config.local.php</code>, or in the hosting's environment variables.</div>
        <?php else: ?>
            <?php if (!empty($error)): ?><div class="notice notice-bad" role="alert" id="loginError"><?= h($error) ?></div><?php endif; ?>
            <?php if (!empty($notice)): ?><div class="notice" role="status"><?= h($notice) ?></div><?php endif; ?>
            <form method="post" action="<?= h(url('/login')) ?>">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="next" value="<?= h($next) ?>">
                <?php if (TOOL_USERNAME !== ''): ?>
                    <label for="username">Login</label>
                    <input id="username" type="text" name="username" value="<?= h($username) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required<?= $username === '' ? ' autofocus' : '' ?>>
                <?php endif; ?>
                <label for="password">Password</label>
                <div class="password">
                    <input id="password" type="password" name="password" autocomplete="current-password" required<?= TOOL_USERNAME === '' || $username !== '' ? ' autofocus' : '' ?>>
                    <button type="button" id="showPassword" aria-controls="password" aria-pressed="false" hidden>Show</button>
                </div>
                <button class="button button-navy button-lg" type="submit">Sign in</button>
            </form>
        <?php endif; ?>
        <p class="login-help">No login yet? <?php if (CONTACT_EMAIL !== ''): ?>Write to <a href="mailto:<?= h(CONTACT_EMAIL) ?>"><?= h(CONTACT_EMAIL) ?></a>.<?php else: ?>Ask the person who runs WebLingo for you.<?php endif; ?> New here? <a href="<?= h(url('/guide')) ?>">Read the guide</a> first.</p>
    </div>
</section>
