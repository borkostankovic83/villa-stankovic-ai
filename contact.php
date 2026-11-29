<?php
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/contact-handler.php';

$activePage = 'contact';
$pageTitle = t('Contact us | Villa Stankovic');
$pageDescription = t('Contact Villa Stankovic to ask about stays and availability in Tivat, Montenegro.');

$contactMapKey = is_string($contactConfig['google_api_key'] ?? null) ? trim($contactConfig['google_api_key']) : '';
$contactPlaceId = is_string($contactConfig['google_place_id'] ?? null) ? trim($contactConfig['google_place_id']) : '';
$contactMapUrl = '';
if ($contactMapKey !== '' && $contactPlaceId !== '') {
    $contactMapUrl = 'https://www.google.com/maps/embed/v1/place?key=' . rawurlencode($contactMapKey)
        . '&q=' . rawurlencode('place_id:' . $contactPlaceId);
}
$contactMapSearchUrl = 'https://www.google.com/maps/search/?api=1&query='
    . rawurlencode('Villa Stankovic, Brace Stipanic 22, Tivat, Montenegro');
$contactSiteKey = is_string($contactSecrets['recaptcha_site_key'] ?? null)
    ? $contactSecrets['recaptcha_site_key']
    : '';

include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main">
    <section class="page-hero page-hero--compact">
        <div class="container">
            <p class="eyebrow eyebrow--light"><?= e(t('We are happy to help')) ?></p>
            <h1><?= e(t("Let's plan your")) ?> <em><?= e(t('stay in Tivat.')) ?></em></h1>
            <p><?= e(t('Ask us about dates, availability or the right apartment for your visit.')) ?></p>
        </div>
    </section>
    <section class="section">
        <div class="container contact-grid">
            <div class="contact-grid__intro">
                <p class="eyebrow"><?= e(t('Get in touch')) ?></p>
                <h2><?= e(t('A personal welcome')) ?> <em><?= e(t('starts here.')) ?></em></h2>
                <p><?= e(t('Call or email us and we will help with your questions and plans for Tivat.')) ?></p>
            </div>
            <div class="contact-card">
                <div class="contact-card__item">
                    <span class="eyebrow"><?= e(t('Call or Viber')) ?></span>
                    <a href="tel:+38267557770">+382 67 557 770</a>
                </div>
                <div class="contact-card__item">
                    <span class="eyebrow"><?= e(t('Email')) ?></span>
                    <a href="mailto:momirkas@gmail.com">momirkas@gmail.com</a>
                </div>
                <div class="contact-card__item">
                    <span class="eyebrow"><?= e(t('Visit')) ?></span>
                    <p>Brace Stipanic 22<br><?= e(t('Tivat, Montenegro')) ?></p>
                </div>
            </div>
        </div>
    </section>
    <section class="section section--soft contact-form-section" id="contact-form">
        <div class="container contact-form-layout">
            <div>
                <p class="eyebrow"><?= e(t('Send us a message')) ?></p>
                <h2><?= e(t('How can we')) ?> <em><?= e(t('help you?')) ?></em></h2>
                <p><?= e(t('Share your dates or questions and we will get back to you.')) ?></p>
            </div>
            <form class="contact-form" method="post" action="<?= e(language_url(current_language())) ?>#contact-form" data-contact-form>
                <?php if (is_array($contactFlash)): ?>
                    <?php $flashType = ($contactFlash['type'] ?? '') === 'success' ? 'success' : 'error'; ?>
                    <div class="form-alert form-alert--<?= e($flashType) ?>" role="<?= $flashType === 'success' ? 'status' : 'alert' ?>">
                        <?= e((string) ($contactFlash['message'] ?? '')) ?>
                    </div>
                <?php endif; ?>
                <p
                    class="contact-form__client-message"
                    data-contact-message
                    data-verification-unavailable="<?= e(t('Verification did not load. Please try again or contact us by phone.')) ?>"
                    data-verification-failed="<?= e(t('Verification failed. Please try again or contact us by phone.')) ?>"
                    role="status"
                    aria-live="polite"
                ></p>
                <div class="contact-form__trap" aria-hidden="true">
                    <label for="contact-company"><?= e(t('Leave this field empty')) ?></label>
                    <input id="contact-company" name="company" type="text" tabindex="-1" autocomplete="off">
                </div>
                <input type="hidden" name="csrf_token" value="<?= e($contactCsrfToken) ?>">
                <input type="hidden" name="recaptcha_response" value="">
                <div class="contact-form__fields">
                    <div class="form-field">
                        <label for="contact-name"><?= e(t('Your name')) ?></label>
                        <input id="contact-name" name="name" type="text" autocomplete="name" maxlength="120" required>
                    </div>
                    <div class="form-field">
                        <label for="contact-email"><?= e(t('Email address')) ?></label>
                        <input id="contact-email" name="email" type="email" autocomplete="email" maxlength="254" required>
                    </div>
                    <div class="form-field contact-form__phone">
                        <label for="contact-phone"><?= e(t('Phone')) ?> <span><?= e(t('(optional)')) ?></span></label>
                        <input id="contact-phone" name="phone" type="tel" autocomplete="tel" maxlength="40">
                    </div>
                    <div class="form-field contact-form__message">
                        <label for="contact-message"><?= e(t('Message')) ?></label>
                        <textarea id="contact-message" name="message" rows="6" maxlength="4000" required></textarea>
                    </div>
                </div>
                <button class="button" type="submit" data-contact-submit><?= e(t('Send message')) ?> <span aria-hidden="true">→</span></button>
                <p class="contact-form__privacy"><?= e(t("Protected by Google reCAPTCHA. Google's privacy policy and terms apply.")) ?></p>
            </form>
        </div>
    </section>
    <section class="section contact-map-section">
        <div class="container contact-map">
            <div class="contact-map__copy">
                <p class="eyebrow"><?= e(t('Find us in Tivat')) ?></p>
                <h2><?= e(t('Come visit')) ?> <em><?= e(t('Villa Stankovic.')) ?></em></h2>
                <p>Brace Stipanic 22<br><?= e(t('Tivat, Montenegro')) ?></p>
                <a class="text-link" href="<?= e($contactMapSearchUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('Open directions in Google Maps')) ?> <span aria-hidden="true">→</span></a>
            </div>
            <?php if ($contactMapUrl !== ''): ?>
                <iframe
                    class="contact-map__frame"
                    src="<?= e($contactMapUrl) ?>"
                    title="<?= e(t('Map showing Villa Stankovic in Tivat, Montenegro')) ?>"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    allowfullscreen
                ></iframe>
            <?php else: ?>
                <div class="contact-map__fallback">
                    <p><?= e(t('The map is temporarily unavailable.')) ?></p>
                    <a class="button button--outline" href="<?= e($contactMapSearchUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('Open Google Maps')) ?></a>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<?php if ($contactSiteKey !== ''): ?>
<script src="https://www.google.com/recaptcha/api.js?render=<?= e($contactSiteKey) ?>" async defer></script>
<script>
(() => {
    const form = document.querySelector('[data-contact-form]');
    const message = document.querySelector('[data-contact-message]');
    const submitButton = document.querySelector('[data-contact-submit]');
    const responseField = form && form.querySelector('[name="recaptcha_response"]');
    const siteKey = <?= json_encode($contactSiteKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let tokenPending = false;

    if (!form || !responseField || !submitButton) {
        return;
    }

    form.addEventListener('submit', (event) => {
        if (responseField.value) {
            return;
        }

        event.preventDefault();
        if (tokenPending) {
            return;
        }
        if (!window.grecaptcha) {
            message.textContent = message.dataset.verificationUnavailable;
            return;
        }

        tokenPending = true;
        submitButton.disabled = true;
        window.grecaptcha.ready(() => {
            window.grecaptcha.execute(siteKey, { action: 'contact' }).then((token) => {
                responseField.value = token;
                form.requestSubmit();
            }).catch(() => {
                tokenPending = false;
                submitButton.disabled = false;
                message.textContent = message.dataset.verificationFailed;
            });
        });
    });
})();
</script>
<?php endif; ?>
</body>
</html>
