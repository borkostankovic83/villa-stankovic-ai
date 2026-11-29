<?php
require __DIR__ . '/includes/functions.php';
$activePage = 'facilities';
$facilities = [
    ['number' => '01', 'title' => 'Summer kitchen', 'text' => 'A practical outdoor kitchen for slow meals and warm evenings.'],
    ['number' => '02', 'title' => 'Outdoor seating', 'text' => 'Take a seat, unwind and enjoy the fresh air.'],
    ['number' => '03', 'title' => 'Parking', 'text' => 'Guest parking is available at the villa.'],
    ['number' => '04', 'title' => 'Close to the beach', 'text' => 'Enjoy the Adriatic coast and the beaches around Tivat.'],
    ['number' => '05', 'title' => 'Villa garden', 'text' => 'A green garden offers a calm place to pause between outings.'],
    ['number' => '06', 'title' => 'Wi-Fi and cable TV', 'text' => 'Wi-Fi and cable television are available in the apartments.'],
    ['number' => '07', 'title' => 'Porto Montenegro', 'text' => 'The marina and its waterfront shops and cafes are within walking distance.'],
    ['number' => '08', 'title' => 'Laundry', 'text' => 'Laundry facilities are available for guests.'],
];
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
                        <span class="facility-card__number"><?= e($facility['number']) ?></span>
                        <h2><?= e(t($facility['title'])) ?></h2>
                        <p><?= e(t($facility['text'])) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
