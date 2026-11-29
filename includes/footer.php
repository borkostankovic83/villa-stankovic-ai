<footer class="site-footer">
    <div class="container site-footer__main">
        <div class="site-footer__brand">
            <a class="brand brand--footer" href="index.php">
                <img src="assets/images/logo-light.png" width="300" height="59" alt="Villa Stankovic">
            </a>
            <p><?= e(t('A warm welcome in the heart of Tivat, Montenegro.')) ?></p>
        </div>
        <div>
            <h2 class="site-footer__heading"><?= e(t('Explore')) ?></h2>
            <a href="apartments.php"><?= e(t('Apartments and rooms')) ?></a>
            <a href="about.php"><?= e(t('Our story')) ?></a>
            <a href="facilities.php"><?= e(t('Facilities')) ?></a>
        </div>
        <div>
            <h2 class="site-footer__heading"><?= e(t('Contact')) ?></h2>
            <a href="tel:+38267557770">+382 67 557 770</a>
            <a href="mailto:momirkas@gmail.com">momirkas@gmail.com</a>
            <span>Brace Stipanic 22, Tivat</span>
        </div>
    </div>
    <div class="site-footer__bottom">
        <div class="container">© <?= date('Y') ?> Villa Stankovic <span><?= e(t('Montenegro, where the mountains meet the sea.')) ?></span></div>
    </div>
</footer>
<script src="assets/js/site.js" defer></script>
