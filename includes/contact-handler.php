<?php

require_once __DIR__ . '/site-config.php';
require_once __DIR__ . '/contact-inquiries.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$siteConfig = villa_site_config();
$contactConfig = is_array($siteConfig['smtp'] ?? null) ? $siteConfig['smtp'] : [];
$contactSecrets = is_array($siteConfig['captcha'] ?? null) ? $siteConfig['captcha'] : [];

if (!isset($_SESSION['contact_csrf_token']) || !is_string($_SESSION['contact_csrf_token'])) {
    $_SESSION['contact_csrf_token'] = bin2hex(random_bytes(32));
}
$contactCsrfToken = $_SESSION['contact_csrf_token'];
$contactFlash = $_SESSION['contact_flash'] ?? null;
unset($_SESSION['contact_flash']);

function contact_post_string(array $post, string $key): string
{
    $value = $post[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

function verify_contact_recaptcha(string $token, string $secret): bool
{
    $formBody = http_build_query([
        'secret' => $secret,
        'response' => $token,
    ]);

    if (function_exists('curl_init')) {
        $request = curl_init('https://www.google.com/recaptcha/api/siteverify');
        if ($request === false) {
            return false;
        }

        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $formBody,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($request);
        $httpStatus = (int) curl_getinfo($request, CURLINFO_HTTP_CODE);
        curl_close($request);
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $formBody,
                'timeout' => 10,
            ],
        ]);
        $response = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, $context);
        $httpStatus = 200;
    }

    if (!is_string($response) || $httpStatus < 200 || $httpStatus >= 300) {
        error_log('Contact form reCAPTCHA verification request failed.');
        return false;
    }

    $result = json_decode($response, true);

    return is_array($result)
        && ($result['success'] ?? false) === true
        && ($result['action'] ?? '') === 'contact'
        && is_numeric($result['score'] ?? null)
        && (float) $result['score'] >= 0.5;
}

function send_contact_email(array $smtpConfig, array $message): bool
{
    $autoloadPath = is_string($smtpConfig['phpmailer_autoload'] ?? null)
        ? trim($smtpConfig['phpmailer_autoload'])
        : '';
    if (!is_file($autoloadPath)) {
        error_log('Contact form could not find the configured PHPMailer autoloader.');
        return false;
    }
    require_once $autoloadPath;

    $requiredSettings = ['host', 'username', 'password', 'smtp_secure', 'port'];
    foreach ($requiredSettings as $setting) {
        if (!isset($smtpConfig[$setting]) || trim((string) $smtpConfig[$setting]) === '') {
            error_log('Contact form SMTP configuration is incomplete.');
            return false;
        }
    }

    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mailer->isSMTP();
        $mailer->Host = (string) $smtpConfig['host'];
        $mailer->SMTPAuth = true;
        $mailer->Username = (string) $smtpConfig['username'];
        $mailer->Password = (string) $smtpConfig['password'];
        $mailer->SMTPSecure = (string) $smtpConfig['smtp_secure'];
        $mailer->Port = (int) $smtpConfig['port'];
        $mailer->CharSet = 'UTF-8';
        $mailer->setFrom('mome@villa-stankovic.com', 'Villa Stankovic Website');
        $mailer->addAddress('momirkas@gmail.com', 'Villa Stankovic');
        $mailer->addAddress('borkostankovic83@yahoo.com');
        $mailer->addAddress('milenastankovic93@icloud.com');
        $mailer->addReplyTo($message['email'], $message['name']);
        $mailer->Subject = t('New Villa Stankovic website inquiry');
        $mailer->Body = t('Name:') . " {$message['name']}\n"
            . t('Email:') . " {$message['email']}\n"
            . t('Phone:') . " {$message['phone']}\n\n"
            . t('Message:') . "\n{$message['message']}";

        return $mailer->send();
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        error_log('Contact form email could not be sent: ' . $exception->getMessage());
        return false;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $language = current_language();
    $flashType = 'error';
    $flashMessage = t('Please check your details and try again.');
    $postedToken = contact_post_string($_POST, 'csrf_token');
    $hasValidToken = hash_equals($contactCsrfToken, $postedToken);
    $name = contact_post_string($_POST, 'name');
    $email = contact_post_string($_POST, 'email');
    $phone = contact_post_string($_POST, 'phone');
    $message = contact_post_string($_POST, 'message');
    $recaptchaToken = contact_post_string($_POST, 'recaptcha_response');
    $honeypot = contact_post_string($_POST, 'company');

    if (!$hasValidToken || $honeypot !== '') {
        $flashMessage = t('Your message could not be verified. Please try again.');
    } elseif (
        $name === ''
        || strlen($name) > 120
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 254
        || strlen($phone) > 40
        || ($phone !== '' && !preg_match('/^[0-9+().\s-]+$/', $phone))
        || $message === ''
        || strlen($message) > 4000
    ) {
        $flashMessage = t('Please check your details and try again.');
    } elseif (
        !request_is_localhost()
        && (
            $recaptchaToken === ''
            || !is_string($contactSecrets['secret'] ?? null)
            || $contactSecrets['secret'] === ''
            || !verify_contact_recaptcha($recaptchaToken, $contactSecrets['secret'])
        )
    ) {
        $flashMessage = t('Verification failed. Please try again or contact us by phone.');
    } else {
        $inquiry = ['name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $message];
        try {
            $inquiryId = contact_inquiry_save($inquiry);
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            error_log('Contact inquiry could not be saved: ' . $exception->getMessage());
            $inquiryId = null;
        }

        if ($inquiryId === null) {
            $flashMessage = t('We could not send your message just now. Please call or email us instead.');
        } else {
            $sent = send_contact_email($contactConfig, $inquiry);
            try {
                contact_inquiry_set_notification($inquiryId, $sent);
            } catch (RuntimeException | mysqli_sql_exception $exception) {
                error_log('Contact inquiry notification status could not be saved: ' . $exception->getMessage());
            }
            if ($sent) {
                $flashType = 'success';
                $flashMessage = t('Thank you. Your message has been sent.');
            } else {
                $flashMessage = t('Your message was saved, but the email notification failed. Please call us if your request is urgent.');
            }
        }
    }

    $_SESSION['contact_flash'] = [
        'type' => $flashType,
        'message' => $flashMessage,
    ];
    header('Location: contact.php?lang=' . rawurlencode($language) . '#contact-form', true, 303);
    exit;
}
