<?php
require __DIR__ . '/includes/functions.php';
$activePage = 'facilities';
$facilities = require __DIR__ . '/includes/facilities.php';
$pageTitle = t('Facilities | Villa Stankovic');
$pageDescription = t('Explore the facilities and nearby attractions at Villa Stankovic in Tivat.');
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main">
    <section class="page-hero page-hero--compact">
        <div class="container">
            <p class="eyebrow eyebrow--light"><?= e(t('The little things matter')) ?></p>
            <h1><?= e(t('Space to relax,')) ?> <em><?= e(t('places to explore.')) ?></em></h1>
            <p><?= e(t('Enjoy the comforts of the villa and discover the best of Tivat just beyond the door.')) ?></p>
        </div>
    </section>
    <section class="section">
        <div class="container">
            <div class="section-heading section-heading--left">
                <div>
                    <p class="eyebrow"><?= e(t('At the villa and nearby')) ?></p>
                    <h2><?= e(t('Make yourself')) ?> <em><?= e(t('comfortable.')) ?></em></h2>
                </div>
            </div>
            <div class="facility-grid">
                <?php foreach ($facilities as $facility): ?>
                    <article class="facility-card">
                        <img class="facility-card__image" src="assets/images/facilities/<?= e($facility['image']) ?>" width="310" height="200" alt="" loading="lazy">
                        <div class="facility-card__body">
                            <span class="facility-card__number"><?= e($facility['number']) ?></span>
                            <h2><?= e($facility['title_' . current_language()]) ?></h2>
                            <p><?= e($facility['description_' . current_language()]) ?></p>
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
