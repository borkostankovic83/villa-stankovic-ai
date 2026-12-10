<?php
require __DIR__ . '/includes/functions.php';
$stays = require __DIR__ . '/includes/stays.php';
$slug = isset($_GET['stay']) && is_string($_GET['stay']) ? $_GET['stay'] : '';
$stay = null;
foreach ($stays as $candidate) {
    if ($candidate['slug'] === $slug) {
        $stay = $candidate;
        break;
    }
}

if ($stay === null) {
    http_response_code(404);
}

$stayPrice = null;
if ($stay !== null) {
    require_once __DIR__ . '/includes/stay-pricing.php';
    $stayPrices = stay_pricing_for_current_year();
    $stayPrice = $stayPrices[$stay['apartment_id']] ?? null;
}

$activePage = 'apartments';
$pageTitle = $stay ? t($stay['name']) . ' | Villa Stankovic' : t('Stay not found | Villa Stankovic');
$pageDescription = $stay
    ? sprintf(t('Discover %s at Villa Stankovic in Tivat, Montenegro.'), t($stay['name']))
    : t('The requested stay could not be found.');
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main">
    <?php if ($stay): ?>
        <section class="detail-hero">
            <img src="assets/images/<?= e($stay['image']) ?>" width="1000" height="667" alt="<?= e(t($stay['name'])) ?>">
            <div class="detail-hero__shade"></div>
            <div class="container detail-hero__content">
                <p class="eyebrow eyebrow--light"><?= e(t($stay['category'])) ?> · <?= e(t('Tivat, Montenegro')) ?></p>
                <h1><?= e(t($stay['name'])) ?></h1>
            </div>
        </section>
        <section class="section detail-gallery" aria-labelledby="gallery-heading">
            <div class="container">
                <div class="section-heading section-heading--left">
                    <div>
                        <p class="eyebrow"><?= e(t('Take a closer look')) ?></p>
                        <h2 id="gallery-heading"><?= e(t('A look around')) ?> <em><?= e(t('your stay.')) ?></em></h2>
                    </div>
                </div>
                <div class="detail-gallery__grid">
                    <?php foreach ($stay['gallery'] as $index => $image): ?>
                        <?php $imageAlt = t($stay['name']) . ' ' . t('photo') . ' ' . ($index + 1); ?>
                        <button
                            class="detail-gallery__tile"
                            type="button"
                            data-gallery-open
                            data-gallery-src="assets/images/<?= e($image) ?>"
                            data-gallery-alt="<?= e($imageAlt) ?>"
                            aria-label="<?= e(sprintf(t('Enlarge %s'), $imageAlt)) ?>"
                        >
                            <img src="assets/images/<?= e($image) ?>" width="1000" height="667" alt="<?= e($imageAlt) ?>" loading="lazy">
                            <span aria-hidden="true"><?= e(t('View photo')) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <section class="section">
            <div class="container detail-content">
                <div>
                    <p class="eyebrow"><?= e(t('Your stay')) ?></p>
                    <h2><?= e(t('A comfortable base for')) ?> <em><?= e(t('time in Tivat.')) ?></em></h2>
                    <?php $description = trim($stay['description_' . current_language()]); ?>
                    <?php if ($description !== ''): ?>
                        <p><?= nl2br(e($description)) ?></p>
                    <?php else: ?>
                        <p><?= e(t('Get in touch with our team for current availability and more details about')) ?> <?= e(t($stay['name'])) ?>. <?= e(t('We will be glad to help you plan your stay.')) ?></p>
                    <?php endif; ?>
                    <p><?= e(sprintf(t('Up to %d guests'), $stay['capacity'])) ?></p>
                    <?php $amenities = array_filter(array_map('trim', preg_split('/\R/u', $stay['amenities_' . current_language()]) ?: []), static fn (string $item): bool => $item !== ''); ?>
                    <?php if ($amenities !== []): ?>
                        <h3><?= e(t('Amenities')) ?></h3>
                        <ul>
                            <?php foreach ($amenities as $amenity): ?><li><?= e($amenity) ?></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <aside class="detail-contact">
                    <p class="eyebrow"><?= e(t('Plan your visit')) ?></p>
                    <h2><?= e(t('Ask us about this stay')) ?></h2>
                    <?php if ($stayPrice !== null): ?>
                        <p class="detail-contact__price"><?= e(t('From')) ?> <strong>€<?= e(format_stay_nightly_rate($stayPrice)) ?></strong> <?= e(t('per night')) ?></p>
                    <?php endif; ?>
                    <a class="button" href="contact.php"><?= e(t('Contact us')) ?></a>
                    <a class="text-link" href="tel:+38267557770"><?= e(t('Call +382 67 557 770')) ?></a>
                </aside>
            </div>
        </section>
        <dialog class="gallery-dialog" data-gallery-dialog aria-label="<?= e(t('Stay photo viewer')) ?>" data-gallery-of="<?= e(t('of')) ?>">
            <button class="gallery-dialog__close" type="button" data-gallery-close aria-label="<?= e(t('Close photo viewer')) ?>">&times;</button>
            <button class="gallery-dialog__step gallery-dialog__step--previous" type="button" data-gallery-previous aria-label="<?= e(t('Previous photo')) ?>">&larr;</button>
            <figure>
                <img data-gallery-viewer alt="">
                <figcaption data-gallery-caption></figcaption>
            </figure>
            <button class="gallery-dialog__step gallery-dialog__step--next" type="button" data-gallery-next aria-label="<?= e(t('Next photo')) ?>">&rarr;</button>
        </dialog>
    <?php else: ?>
        <section class="page-hero page-hero--compact">
            <div class="container">
                <p class="eyebrow eyebrow--light">Villa Stankovic</p>
                <h1><?= e(t('Stay not')) ?> <em><?= e(t('found')) ?></em></h1>
                <p><?= e(t('This accommodation may have moved. Browse all available stays to find your place in Tivat.')) ?></p>
                <a class="button button--light" href="apartments.php"><?= e(t('Browse all stays')) ?></a>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
