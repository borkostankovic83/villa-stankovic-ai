<a class="skip-link" href="#main"><?= e(t('Skip to content')) ?></a>
<div class="topbar">
    <div class="container topbar__inner">
        <span><?= e(t('Tivat, Montenegro')) ?></span>
        <div class="topbar__actions">
            <a href="tel:+38267557770"><?= e(t('Call or Viber: +382 67 557 770')) ?></a>
            <div class="language-switch" role="group" aria-label="<?= e(t('Choose language')) ?>">
                <a href="<?= e(language_url('cnr')) ?>" lang="cnr-Latn-ME" aria-label="<?= e(t('Montenegrin')) ?>" title="<?= e(t('Montenegrin')) ?>"<?= current_language() === 'cnr' ? ' aria-current="true"' : '' ?>>
                    <span class="language-switch__code" aria-hidden="true">ME</span>
                </a>
                <a href="<?= e(language_url('en')) ?>" lang="en" aria-label="<?= e(t('English')) ?>" title="<?= e(t('English')) ?>"<?= current_language() === 'en' ? ' aria-current="true"' : '' ?>>
                    <span class="language-switch__code" aria-hidden="true">EN</span>
                </a>
            </div>
        </div>
    </div>
</div>
<header class="site-header">
    <div class="container site-header__inner">
        <a class="brand" href="index.php" aria-label="<?= e(t('Villa Stankovic home')) ?>">
            <img src="assets/images/brand/logo-public.png" width="300" height="69" alt="Villa Stankovic">
        </a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" data-menu-toggle>
            <span class="menu-toggle__label"><?= e(t('Menu')) ?></span>
            <span class="menu-toggle__icon" aria-hidden="true"><span></span><span></span></span>
        </button>
        <nav class="navigation" id="primary-navigation" aria-label="<?= e(t('Main navigation')) ?>">
            <a href="index.php"<?= ($activePage ?? '') === 'home' ? ' aria-current="page"' : '' ?>><?= e(t('Home')) ?></a>
            <a href="apartments.php"<?= ($activePage ?? '') === 'apartments' ? ' aria-current="page"' : '' ?>><?= e(t('Apartments')) ?></a>
            <a href="about.php"<?= ($activePage ?? '') === 'about' ? ' aria-current="page"' : '' ?>><?= e(t('Our story')) ?></a>
            <a href="facilities.php"<?= ($activePage ?? '') === 'facilities' ? ' aria-current="page"' : '' ?>><?= e(t('Facilities')) ?></a>
            <a class="button button--small navigation__cta" href="contact.php"><?= e(t('Get in touch')) ?></a>
        </nav>
    </div>
</header>
