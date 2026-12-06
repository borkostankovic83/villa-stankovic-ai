<?php
require __DIR__ . '/includes/functions.php';
$stays = require __DIR__ . '/includes/stays.php';
$activePage = 'home';
$pageTitle = t('Villa Stankovic | A stay in Tivat, Montenegro');
$pageDescription = t('Find your place in Tivat. Explore apartments and rooms at Villa Stankovic, close to the sea and Porto Montenegro.');
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main">
    <section class="hero carousel slide carousel-fade" id="home-hero" aria-label="<?= e(t('Villa Stankovic photo gallery')) ?>">
        <div class="carousel-inner hero__slides">
            <div class="carousel-item active">
                <img class="hero__image" src="assets/images/hero/hero-slide-1.jpg" width="1920" height="1282" alt="" fetchpriority="high">
            </div>
            <div class="carousel-item">
                <img class="hero__image" src="assets/images/hero/hero-slide-2.jpg" width="1920" height="1282" alt="" loading="lazy">
            </div>
            <div class="carousel-item">
                <img class="hero__image" src="assets/images/hero/hero-slide-3.jpg" width="1920" height="1282" alt="" loading="lazy">
            </div>
        </div>
        <div class="hero__shade"></div>
        <button class="carousel-control-prev hero__control" type="button" data-bs-target="#home-hero" data-bs-slide="prev">
            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
            <span class="visually-hidden"><?= e(t('Previous slide')) ?></span>
        </button>
        <button class="carousel-control-next hero__control" type="button" data-bs-target="#home-hero" data-bs-slide="next">
            <span class="carousel-control-next-icon" aria-hidden="true"></span>
            <span class="visually-hidden"><?= e(t('Next slide')) ?></span>
        </button>
        <button class="hero__toggle" type="button" data-hero-toggle aria-label="<?= e(t('Pause slideshow')) ?>" data-play-label="<?= e(t('Play slideshow')) ?>">
            <span data-hero-toggle-icon aria-hidden="true">Ⅱ</span>
            <span class="visually-hidden" data-hero-toggle-label><?= e(t('Pause slideshow')) ?></span>
        </button>
        <div class="container hero__content">
            <p class="eyebrow eyebrow--light"><?= e(t('Villa Stankovic · Tivat, Montenegro')) ?></p>
            <h1><?= e(t('A little closer to the')) ?> <em><?= e(t('Adriatic')) ?></em></h1>
            <p class="hero__intro"><?= e(t('Make yourself at home in Tivat, with the Bay of Kotor, the waterfront and the rhythm of the town close by.')) ?></p>
            <div class="hero__actions">
                <a class="button" href="apartments.php"><?= e(t('Explore our stays')) ?></a>
                <a class="text-link text-link--light" href="contact.php"><?= e(t('Plan your visit')) ?> <span aria-hidden="true">→</span></a>
            </div>
            <div class="hero__note"><span class="hero__note-mark" aria-hidden="true">✦</span> <?= e(t('A welcoming place to stay in Tivat')) ?></div>
        </div>
        <a class="hero__scroll" href="#welcome"><span aria-hidden="true">↓</span> <?= e(t('Discover the villa')) ?></a>
    </section>

    <section class="welcome section" id="welcome">
        <div class="container welcome__grid">
            <div>
                <p class="eyebrow"><?= e(t('A place to settle in')) ?></p>
                <h2><?= e(t('Discover Tivat at')) ?> <em><?= e(t('your own pace.')) ?></em></h2>
            </div>
            <div class="welcome__copy">
                <p><?= e(t('Villa Stankovic brings together apartments and rooms in a friendly, relaxed setting. Enjoy a comfortable base for days by the water, evenings around town and exploring the Bay of Kotor.')) ?></p>
                <a class="text-link" href="about.php"><?= e(t('Get to know us')) ?> <span aria-hidden="true">→</span></a>
            </div>
        </div>
        <div class="container welcome__highlights">
            <div><span class="highlight__number">01</span><span><?= e(t('Stay your way')) ?></span></div>
            <div><span class="highlight__number">02</span><span><?= e(t('Discover Tivat')) ?></span></div>
            <div><span class="highlight__number">03</span><span><?= e(t('Feel at home')) ?></span></div>
        </div>
    </section>

    <section class="stays-section section section--soft">
        <div class="container">
            <div class="section-heading">
                <div>
                    <p class="eyebrow"><?= e(t('Find your place')) ?></p>
                    <h2><?= e(t('Stays for')) ?> <em><?= e(t('every kind of escape.')) ?></em></h2>
                </div>
                <a class="text-link section-heading__link" href="apartments.php"><?= e(t('View all stays')) ?> <span aria-hidden="true">→</span></a>
            </div>
            <div class="stay-grid">
                <?php foreach (array_slice($stays, 0, 3) as $index => $stay): ?>
                    <article class="stay-card">
                        <a class="stay-card__image-link" href="apartment.php?stay=<?= e($stay['slug']) ?>" aria-label="<?= e(sprintf(t('Explore %s'), t($stay['name']))) ?>">
                            <img class="stay-card__image" src="assets/images/<?= e($stay['image']) ?>" width="1000" height="667" alt="<?= e(t($stay['name'])) ?>" loading="lazy">
                            <span class="stay-card__number">0<?= $index + 1 ?></span>
                        </a>
                        <div class="stay-card__body">
                            <p class="eyebrow"><?= e(t($stay['category'])) ?></p>
                            <h3><?= e(t($stay['name'])) ?></h3>
                            <a class="text-link" href="apartment.php?stay=<?= e($stay['slug']) ?>"><?= e(t('Discover this stay')) ?> <span aria-hidden="true">→</span></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="location section">
        <div class="container location__grid">
            <div class="location__photo">
                <img src="assets/images/stays/stay-condo.jpg" width="1000" height="667" alt="<?= e(t('A welcoming space at Villa Stankovic')) ?>" loading="lazy">
                <span class="location__caption"><?= e(t('Tivat · Bay of Kotor')) ?></span>
            </div>
            <div class="location__copy">
                <p class="eyebrow"><?= e(t('Make the most of your stay')) ?></p>
                <h2><?= e(t('Sea air, warm days,')) ?> <em><?= e(t('and room to unwind.')) ?></em></h2>
                <p><?= e(t('From a quiet morning in the garden to an evening stroll along the waterfront, Tivat makes it easy to slow down and find your own rhythm.')) ?></p>
                <a class="button button--outline" href="facilities.php"><?= e(t('Explore the facilities')) ?></a>
            </div>
        </div>
    </section>

    <section class="contact-banner">
        <div class="container contact-banner__inner">
            <div>
                <p class="eyebrow eyebrow--light"><?= e(t('Your Tivat stay starts here')) ?></p>
                <h2><?= e(t('Have a question?')) ?> <em><?= e(t('We would love to help.')) ?></em></h2>
            </div>
            <a class="button button--light" href="contact.php"><?= e(t('Contact Villa Stankovic')) ?> <span aria-hidden="true">→</span></a>
        </div>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
