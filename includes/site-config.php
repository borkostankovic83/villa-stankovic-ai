<?php

declare(strict_types=1);

function villa_site_config_path(): string
{
    $configuredPath = getenv('VILLA_STANKOVIC_CONFIG');

    return is_string($configuredPath) && trim($configuredPath) !== ''
        ? trim($configuredPath)
        : 'C:\\xampp\\htdocs\\villa_stankovic_config.php';
}

function villa_site_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $configPath = villa_site_config_path();
    if (!is_file($configPath)) {
        $config = [];

        return $config;
    }

    $loadedConfig = require $configPath;
    if (!is_array($loadedConfig)) {
        throw new RuntimeException('The Villa Stankovic configuration is invalid.');
    }

    $config = $loadedConfig;

    return $config;
}
