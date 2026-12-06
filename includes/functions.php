<?php

declare(strict_types=1);

function current_language(): string
{
    static $language = null;

    if ($language !== null) {
        return $language;
    }

    $requestedLanguage = $_GET['lang'] ?? null;
    if ($requestedLanguage === 'sr') {
        $requestedLanguage = 'cnr';
    }

    if (is_string($requestedLanguage) && in_array($requestedLanguage, ['en', 'cnr'], true)) {
        $language = $requestedLanguage;
        if (!headers_sent()) {
            setcookie('villa_language', $language, [
                'expires' => time() + 31536000,
                'path' => '/',
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        return $language;
    }

    $savedLanguage = $_COOKIE['villa_language'] ?? null;
    if ($savedLanguage === 'sr') {
        $savedLanguage = 'cnr';
    }

    $language = is_string($savedLanguage) && in_array($savedLanguage, ['en', 'cnr'], true)
        ? $savedLanguage
        : 'en';

    return $language;
}

function language_url(string $language): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $query = $_GET;
    unset($query['lang']);
    $query['lang'] = $language;

    return (is_string($path) ? $path : '/') . '?' . http_build_query($query);
}

function t(string $source): string
{
    static $dictionaries = [];
    $language = current_language();

    if (!isset($dictionaries[$language])) {
        $dictionaryPath = __DIR__ . '/translations/' . $language . '.php';
        $dictionary = is_file($dictionaryPath) ? require $dictionaryPath : [];
        $dictionaries[$language] = is_array($dictionary) ? $dictionary : [];
    }

    $translation = $dictionaries[$language][$source] ?? $source;

    return is_string($translation) ? $translation : $source;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function request_is_localhost(): bool
{
    $hostHeader = $_SERVER['HTTP_HOST'] ?? '';
    $host = is_string($hostHeader) ? parse_url('http://' . $hostHeader, PHP_URL_HOST) : false;
    $host = is_string($host) ? strtolower(trim($host, '[]')) : '';
    if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return false;
    }

    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!is_string($remoteAddress) || filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        return false;
    }

    $packedAddress = inet_pton($remoteAddress);
    if (!is_string($packedAddress)) {
        return false;
    }

    if (strlen($packedAddress) === 4) {
        return ord($packedAddress[0]) === 127;
    }

    if ($packedAddress === inet_pton('::1')) {
        return true;
    }

    return substr($packedAddress, 0, 12) === str_repeat("\0", 10) . "\xff\xff"
        && ord($packedAddress[12]) === 127;
}
