<?php

require __DIR__ . '/includes/functions.php';
if (!request_is_localhost()) {
    http_response_code(404);
    exit('Not found.');
}
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/booking-search.php';

$arrivalInput = is_string($_GET['arrival'] ?? null) ? trim($_GET['arrival']) : '';
$departureInput = is_string($_GET['departure'] ?? null) ? trim($_GET['departure']) : '';
$guestsInput = is_string($_GET['guests'] ?? null) ? trim($_GET['guests']) : '2';
$hasSearch = isset($_GET['arrival']) || isset($_GET['departure']) || isset($_GET['guests']);
$error = '';
$options = [];
$staysById = [];

try {
    $stays = require __DIR__ . '/includes/stays.php';
    foreach ($stays as $stay) {
        $staysById[(int) $stay['apartment_id']] = $stay;
    }
    if ($hasSearch) {
        $arrival = booking_search_parse_day($arrivalInput);
        $departure = booking_search_parse_day($departureInput);
        $guests = filter_var($guestsInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($arrival === null || $departure === null || $arrival < new DateTimeImmutable('today')
            || $departure <= $arrival || !is_int($guests)) {
            $error = t('Choose valid future dates and a positive number of guests.');
        } else {
            $options = booking_search_combinations(
                booking_search_available_rooms(database_connection(), $arrival, $departure),
                $guests
            );
            foreach ($options as $option) {
                foreach ($option['rooms'] as $room) {
                    if (!isset($staysById[$room['id']])) {
                        throw new RuntimeException('A searchable room has no public stay details.');
                    }
                }
            }
        }
    }
} catch (RuntimeException | mysqli_sql_exception | InvalidArgumentException $exception) {
    error_log('Guest room search failed: ' . $exception->getMessage());
    $error = t('Room options could not be loaded. Please contact us.');
    $options = [];
}

$activePage = 'apartments';
$pageTitle = t('Find your stay | Villa Stankovic');
$pageDescription = t('Explore room options for your dates and request a quote.');
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main id="main">
    <section class="page-hero page-hero--compact">
        <div class="container">
            <p class="eyebrow eyebrow--light"><?= e(t('Your Tivat stay starts here')) ?></p>
            <h1><?= e(t('Find your')) ?> <em><?= e(t('perfect stay.')) ?></em></h1>
            <p><?= e(t('Choose your dates and discover the spaces that fit your group.')) ?></p>
        </div>
    </section>
    <section class="section section--soft">
        <div class="container">
            <p class="search-preview-notice"><?= e(t('Local preview: platform calendars are not synced yet. All availability must be confirmed by our team.')) ?></p>
            <form class="stay-search-form" method="get">
                <input type="hidden" name="lang" value="<?= e(current_language()) ?>">
                <div class="form-field"><label for="stay-arrival"><?= e(t('Arrival')) ?></label><input id="stay-arrival" type="date" name="arrival" value="<?= e($arrivalInput) ?>" required></div>
                <div class="form-field"><label for="stay-departure"><?= e(t('Departure')) ?></label><input id="stay-departure" type="date" name="departure" value="<?= e($departureInput) ?>" required></div>
                <div class="form-field"><label for="stay-guests"><?= e(t('Guests')) ?></label><input id="stay-guests" type="number" name="guests" min="1" step="1" value="<?= e($guestsInput) ?>" required></div>
                <button class="button" type="submit"><?= e(t('Find my stay')) ?></button>
            </form>
            <?php if ($error !== ''): ?>
                <div class="form-alert form-alert--error" role="alert"><?= e($error) ?></div>
            <?php elseif ($hasSearch): ?>
                <div class="stay-search-heading">
                    <p class="eyebrow"><?= e(t('Made for your group')) ?></p>
                    <h2><?= e(t('Your room options')) ?></h2>
                    <p><?= e(t('Prices are for your entire stay. Your request is not a confirmed booking.')) ?></p>
                </div>
                <?php if ($options === []): ?>
                    <p><?= e(t('No matching rooms were found for these dates. Please contact us and we will help.')) ?></p>
                    <a class="button" href="contact.php"><?= e(t('Contact us')) ?></a>
                <?php else: ?>
                    <div class="stay-search-options">
                        <?php foreach ($options as $index => $option): ?>
                            <?php
                            $quoteUrl = 'contact.php?' . http_build_query([
                                'lang' => current_language(), 'quote_arrival' => $arrivalInput,
                                'quote_departure' => $departureInput, 'quote_guests' => $guestsInput,
                                'quote_rooms' => array_column($option['rooms'], 'id'),
                            ]) . '#contact-form';
                            ?>
                            <article class="stay-search-option">
                                <div class="stay-search-option__top">
                                    <div>
                                        <?php if ($index === 0): ?><p class="stay-search-option__badge"><?= e(t('Recommended fit')) ?></p><?php endif; ?>
                                        <h3><?= e(sprintf(t('Up to %d guests'), $option['capacity'])) ?></h3>
                                    </div>
                                    <strong><?= $option['total_cents'] === null ? e(t('Contact us for a quote')) : '€' . e(number_format($option['total_cents'] / 100, 2, '.', ',')) ?></strong>
                                </div>
                                <div class="stay-search-option__rooms">
                                    <?php foreach ($option['rooms'] as $room): ?>
                                        <?php $stay = $staysById[$room['id']]; ?>
                                        <div class="stay-search-room">
                                            <a href="apartment.php?stay=<?= e($stay['slug']) ?>"><img src="assets/images/<?= e($stay['image']) ?>" alt="<?= e(t($stay['name'])) ?>" loading="lazy"></a>
                                            <div>
                                                <h4><?= e(t($stay['name'])) ?></h4>
                                                <p><?= e(sprintf(t('Up to %d guests'), $room['capacity'])) ?></p>
                                                <a class="text-link" href="apartment.php?stay=<?= e($stay['slug']) ?>"><?= e(t('View details')) ?> →</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="stay-search-option__footer">
                                    <span><?= e(t('Availability will be confirmed by our team.')) ?></span>
                                    <a class="button button--small" href="<?= e($quoteUrl) ?>"><?= e(t('Request a quote')) ?></a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
