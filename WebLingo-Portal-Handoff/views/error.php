<div class="center-page">
    <section class="card narrow">
        <span class="eyebrow">Something went wrong</span>
        <h1 class="h2"><?= h(isset($message) ? $message : 'Unexpected error') ?></h1>
        <p class="muted">Go back and try again.</p>
        <a class="btn btn-primary" href="<?= h(url(Auth::toolUnlocked() ? '/tool' : '/')) ?>"><?= Auth::toolUnlocked() ? 'Back to the tool' : 'Go to the home page' ?></a>
    </section>
</div>
