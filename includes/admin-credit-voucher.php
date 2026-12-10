<?php

declare(strict_types=1);

require_once __DIR__ . '/admin-credits.php';

function admin_credit_voucher_load(mysqli $connection, int $id): ?array
{
    $statement = $connection->prepare(
        'SELECT c.id, c.guest_name, c.amount, c.issued_on, c.expires_on, c.legacy_reference,
            (SELECT COALESCE(SUM(amount), 0) FROM guest_credit_uses WHERE credit_id = c.id) AS used,
            NOW() AS balance_at, CURDATE() AS today
         FROM guest_credits c WHERE c.id = ?'
    );
    $statement->bind_param('i', $id);
    $statement->execute();
    $credit = $statement->get_result()->fetch_assoc();
    $statement->close();
    return is_array($credit) ? $credit : null;
}

function admin_credit_voucher_reference(array $credit): string
{
    return $credit['legacy_reference'] !== null && $credit['legacy_reference'] !== ''
        ? (string) $credit['legacy_reference']
        : 'CREDIT-' . str_pad((string) $credit['id'], 6, '0', STR_PAD_LEFT);
}

function admin_credit_voucher_render(array $credit): string
{
    $amount = admin_credit_cents((string) $credit['amount']);
    $used = admin_credit_cents((string) $credit['used']);
    if ($amount === null || $used === null || $used > $amount) {
        throw new RuntimeException('Invalid credit balance.');
    }
    $balance = $amount - $used;
    $expired = $credit['expires_on'] < $credit['today'];
    $issued = new DateTimeImmutable((string) $credit['issued_on']);
    $expires = new DateTimeImmutable((string) $credit['expires_on']);
    $asOf = new DateTimeImmutable((string) $credit['balance_at']);
    ob_start();
    ?>
    <article class="credit-voucher">
        <div class="credit-voucher__brand">VILLA STANKOVIC <small>TIVAT · MONTENEGRO</small></div>
        <p class="credit-voucher__eyebrow">A FUTURE STAY WITH US</p>
        <h1>Stay credit voucher</h1>
        <p class="credit-voucher__intro">Prepared for <strong><?= e((string) $credit['guest_name']) ?></strong></p>
        <div class="credit-voucher__value">
            <span>Remaining credit</span>
            <strong><?= e(admin_credit_amount($balance)) ?> €</strong>
        </div>
        <table class="credit-voucher__details"><tr>
            <td><span>Valid through</span><strong><?= e($expires->format('d M Y')) ?></strong></td>
            <td><span>Voucher reference</span><strong><?= e(admin_credit_voucher_reference($credit)) ?></strong></td>
        </tr><tr>
            <td><span>Issued</span><strong><?= e($issued->format('d M Y')) ?></strong></td>
            <td><span>Balance shown on</span><strong><?= e($asOf->format('d M Y, H:i')) ?></strong></td>
        </tr></table>
        <?php if ($expired): ?><p class="credit-voucher__status">Expired — this credit is not available for use.</p>
        <?php elseif ($balance === 0): ?><p class="credit-voucher__status">Fully used — no credit remains.</p><?php endif; ?>
        <p class="credit-voucher__terms">Use this credit toward a future reservation, subject to availability. Please contact Villa Stankovic and quote the voucher reference. The balance shown may change after credit is used.</p>
    </article>
    <?php
    return (string) ob_get_clean();
}

function admin_credit_voucher_pdf(string $voucher, string $stylesheet): string
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Voucher PDF dependencies are not installed.');
    }
    require_once $autoload;
    $options = new \Dompdf\Options();
    $options->setIsRemoteEnabled(false);
    $options->setIsFontSubsettingEnabled(true);
    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>' . $stylesheet . '</style></head><body>' . $voucher . '</body></html>', 'UTF-8');
    $dompdf->setPaper('A4');
    $dompdf->render();
    return $dompdf->output();
}
