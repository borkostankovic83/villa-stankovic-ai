<?php
require __DIR__ . '/includes/functions.php';
$activePage = 'about';
$pageTitle = t('Our story | Villa Stankovic');
$pageDescription = t('Get to know Villa Stankovic, a welcoming place to stay in Tivat, Montenegro.');
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main">
    <section class="page-hero page-hero--compact">
        <div class="container">
            <p class="eyebrow eyebrow--light"><?= e(t('A warm welcome in Tivat')) ?></p>
            <h1><?= e(t('Feel at home')) ?> <em><?= e(t('by the bay.')) ?></em></h1>
            <p><?= e(t('Villa Stankovic is a relaxed base for discovering Tivat and the Bay of Kotor.')) ?></p>
        </div>
    </section>
    <section class="section">
        <div class="container story-grid">
            <div class="story-grid__image">
                <img src="assets/images/hero/hero.jpg" width="1600" height="1069" alt="<?= e(t('Villa Stankovic in Tivat')) ?>" loading="lazy">
            </div>
            <div class="story-grid__copy">
                <p class="eyebrow"><?= e(t('Our story')) ?></p>
                <h2><?= e(t('A little local warmth goes')) ?> <em><?= e(t('a long way.')) ?></em></h2>
                <p><?= e(t('We want every guest to feel comfortable, looked after and free to enjoy their time in Tivat. Our villa is a peaceful place to return to after a day by the sea or exploring the coast.')) ?></p>
                <p><?= e(t('Porto Montenegro, the town centre and the waterfront are all close by, making it easy to discover the local cafes, beaches and the beautiful Bay of Kotor.')) ?></p>
                <a class="text-link" href="contact.php"><?= e(t('Say hello')) ?> <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
