<?php

declare(strict_types=1);

function current_language(): string
{
    static $language = null;

    if ($language !== null) {
        return $language;
    }

    $requestedLanguage = $_GET['lang'] ?? null;
    if (is_string($requestedLanguage) && in_array($requestedLanguage, ['en', 'sr'], true)) {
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
    $language = is_string($savedLanguage) && in_array($savedLanguage, ['en', 'sr'], true)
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
