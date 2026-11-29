<a class="skip-link" href="#main"><?= e(t('Skip to content')) ?></a>
<div class="topbar">
    <div class="container topbar__inner">
        <span><?= e(t('Tivat, Montenegro')) ?></span>
        <div class="topbar__actions">
            <a href="tel:+38267557770"><?= e(t('Call or Viber: +382 67 557 770')) ?></a>
            <div class="language-switch" role="group" aria-label="<?= e(t('Choose language')) ?>">
                <a href="<?= e(language_url('sr')) ?>" lang="sr-Latn" aria-label="<?= e(t('Serbian')) ?>" title="<?= e(t('Serbian')) ?>"<?= current_language() === 'sr' ? ' aria-current="true"' : '' ?>>
                    <svg class="language-switch__flag" viewBox="0 0 24 16" aria-hidden="true">
                        <rect width="24" height="16" fill="#c8102e"/>
                        <rect x=".6" y=".6" width="22.8" height="14.8" fill="none" stroke="#d6aa50" stroke-width="1.2"/>
                        <path d="M12 3.1 10.2 2l-.8 1.3-1.8-.5 1 1.9-1.8.4 2.7 1.6-.6 2.4 2.5-1.4.6 2 .6-2 2.5 1.4-.6-2.4 2.7-1.6-1.8-.4 1-1.9-1.8.5L13.8 2z" fill="#d6aa50"/>
                    </svg>
                </a>
                <a href="<?= e(language_url('en')) ?>" lang="en" aria-label="<?= e(t('English')) ?>" title="<?= e(t('English')) ?>"<?= current_language() === 'en' ? ' aria-current="true"' : '' ?>>
                    <svg class="language-switch__flag" viewBox="0 0 24 16" aria-hidden="true">
                        <rect width="24" height="16" fill="#fff"/>
                        <path d="M0 0h24v1.23H0zm0 2.46h24v1.23H0zm0 2.46h24v1.23H0zm0 2.46h24v1.23H0zm0 2.46h24v1.23H0zm0 2.46h24v1.23H0zm0 2.46h24V16H0z" fill="#b22234"/>
                        <rect width="10.5" height="8.6" fill="#3c3b6e"/>
                        <g fill="#fff">
                            <circle cx="1.5" cy="1.2" r=".35"/><circle cx="3.3" cy="1.2" r=".35"/><circle cx="5.1" cy="1.2" r=".35"/><circle cx="6.9" cy="1.2" r=".35"/><circle cx="8.7" cy="1.2" r=".35"/>
                            <circle cx="2.4" cy="2.5" r=".35"/><circle cx="4.2" cy="2.5" r=".35"/><circle cx="6" cy="2.5" r=".35"/><circle cx="7.8" cy="2.5" r=".35"/>
                            <circle cx="1.5" cy="3.8" r=".35"/><circle cx="3.3" cy="3.8" r=".35"/><circle cx="5.1" cy="3.8" r=".35"/><circle cx="6.9" cy="3.8" r=".35"/><circle cx="8.7" cy="3.8" r=".35"/>
                            <circle cx="2.4" cy="5.1" r=".35"/><circle cx="4.2" cy="5.1" r=".35"/><circle cx="6" cy="5.1" r=".35"/><circle cx="7.8" cy="5.1" r=".35"/>
                            <circle cx="1.5" cy="6.4" r=".35"/><circle cx="3.3" cy="6.4" r=".35"/><circle cx="5.1" cy="6.4" r=".35"/><circle cx="6.9" cy="6.4" r=".35"/><circle cx="8.7" cy="6.4" r=".35"/>
                            <circle cx="2.4" cy="7.7" r=".35"/><circle cx="4.2" cy="7.7" r=".35"/><circle cx="6" cy="7.7" r=".35"/><circle cx="7.8" cy="7.7" r=".35"/>
                        </g>
                        <rect x=".3" y=".3" width="23.4" height="15.4" fill="none" stroke="rgba(255,255,255,.35)" stroke-width=".6"/>
                    </svg>
                </a>
            </div>
        </div>
    </div>
</div>
<header class="site-header">
    <div class="container site-header__inner">
        <a class="brand" href="index.php" aria-label="<?= e(t('Villa Stankovic home')) ?>">
            <img src="assets/images/logo-cropped.png" width="300" height="59" alt="Villa Stankovic">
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
