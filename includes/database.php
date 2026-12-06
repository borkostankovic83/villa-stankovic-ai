<?php

declare(strict_types=1);

require_once __DIR__ . '/site-config.php';

function database_connection(): mysqli
{
    static $connection = null;
    if ($connection instanceof mysqli) {
        return $connection;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $siteConfigPath = villa_site_config_path();
    if (is_file($siteConfigPath)) {
        $siteConfig = villa_site_config();
        $config = $siteConfig['database'] ?? null;
        if (!is_array($config)) {
            throw new RuntimeException('The shared configuration is missing database settings.');
        }
    } else {
        $legacyConfigPath = __DIR__ . '/database-secrets.php';
        if (!is_file($legacyConfigPath)) {
            throw new RuntimeException('Database settings are not configured.');
        }

        $config = require $legacyConfigPath;
        if (!is_array($config)) {
            throw new RuntimeException('Database settings are invalid.');
        }
    }

    if (is_string($config['connection_file'] ?? null) && $config['connection_file'] !== '') {
        $connectionFile = realpath($config['connection_file']);
        if ($connectionFile === false || !is_file($connectionFile)) {
            throw new RuntimeException('The existing database connection file was not found.');
        }

        require $connectionFile;
        if (!isset($dbc) || !$dbc instanceof mysqli) {
            throw new RuntimeException('The existing database connection file did not provide a MySQL connection.');
        }

        $connection = $dbc;
        $connection->set_charset('utf8mb4');

        return $connection;
    }

    foreach (['host', 'database', 'username', 'password'] as $requiredKey) {
        if (!is_string($config[$requiredKey] ?? null)) {
            throw new RuntimeException('Database settings are incomplete.');
        }
    }

    $host = trim($config['host']);
    $database = trim($config['database']);
    $username = trim($config['username']);
    $port = $config['port'] ?? 3306;
    if ($host === '' || $database === '' || $username === '' || !is_int($port) || $port < 1 || $port > 65535) {
        throw new RuntimeException('Database settings are incomplete.');
    }

    $connection = new mysqli($host, $username, $config['password'], $database, $port);
    $connection->set_charset('utf8mb4');

    return $connection;
}
