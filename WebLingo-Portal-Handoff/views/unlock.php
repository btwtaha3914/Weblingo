<div class="center-page">
    <form class="card narrow" method="post" action="<?= h(url('/unlock')) ?>">
        <div class="brand brand-lg"><span class="brand-mark">W</span><span><?= h(APP_NAME) ?></span></div>
        <p class="muted">Enter the tool password to continue.</p>
        <?php if (!empty($error)): ?>
            <div class="alert alert-error" role="alert"><?= h($error) ?></div>
        <?php endif; ?>
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" autocomplete="current-password" required autofocus>
        </label>
        <button class="btn btn-primary btn-block" type="submit">Open the tool</button>
    </form>
</div>
