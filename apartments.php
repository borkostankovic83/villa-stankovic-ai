<?php
require __DIR__ . '/includes/functions.php';
$stays = require __DIR__ . '/includes/stays.php';
require_once __DIR__ . '/includes/stay-pricing.php';
$stayPrices = stay_pricing_for_current_year();
$activePage = 'apartments';
$pageTitle = t('Apartments and rooms | Villa Stankovic');
$pageDescription = t('Explore apartments and rooms at Villa Stankovic in Tivat, Montenegro.');
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main">
    <section class="page-hero page-hero--compact">
        <div class="container">
            <p class="eyebrow eyebrow--light"><?= e(t('Find your place')) ?></p>
            <h1><?= e(t('Our apartments & rooms')) ?></h1>
            <p><?= e(t('Choose the kind of stay that feels right, then get in touch with us for availability and seasonal rates.')) ?></p>
        </div>
    </section>
    <section class="section">
        <div class="container">
            <div class="catalog-intro">
                <p class="eyebrow"><?= e(t('Villa Stankovic · Tivat')) ?></p>
                <p><?= e(t('From a cozy room to a spacious apartment, explore the stays available at Villa Stankovic. We are happy to help you find the right fit for your visit.')) ?></p>
                <?php if (request_is_localhost()): ?><a class="button button--small" href="find-stay.php"><?= e(t('Find my stay')) ?></a><?php endif; ?>
            </div>
            <div class="stay-grid stay-grid--catalog">
                <?php foreach ($stays as $index => $stay): ?>
                    <article class="stay-card">
                        <a class="stay-card__image-link" href="apartment.php?stay=<?= e($stay['slug']) ?>" aria-label="<?= e(sprintf(t('Explore %s'), t($stay['name']))) ?>">
                            <img class="stay-card__image" src="assets/images/<?= e($stay['image']) ?>" width="1000" height="667" alt="<?= e(t($stay['name'])) ?>" loading="lazy">
                            <span class="stay-card__number"><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span>
                        </a>
                        <div class="stay-card__body">
                            <p class="eyebrow"><?= e(t($stay['category'])) ?></p>
                            <h2><?= e(t($stay['name'])) ?></h2>
                            <?php if (isset($stayPrices[$stay['apartment_id']])): ?>
                                <p class="stay-card__price"><?= e(t('From')) ?> <strong>€<?= e(format_stay_nightly_rate($stayPrices[$stay['apartment_id']])) ?></strong> <?= e(t('per night')) ?></p>
                            <?php endif; ?>
                            <a class="text-link" href="apartment.php?stay=<?= e($stay['slug']) ?>"><?= e(t('View details')) ?> <span aria-hidden="true">→</span></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
