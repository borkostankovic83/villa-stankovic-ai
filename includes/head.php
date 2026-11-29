<?php
$pageTitle = $pageTitle ?? t('Villa Stankovic | Stay in Tivat, Montenegro');
$pageDescription = $pageDescription ?? t('Apartments and rooms in Tivat, Montenegro, close to the Adriatic coast and Porto Montenegro.');
?>
<!doctype html>
<html lang="<?= current_language() === 'sr' ? 'sr-Latn' : 'en' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="#202935">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <link rel="preload" href="assets/css/site.css" as="style">
    <link rel="stylesheet" href="assets/css/site.css">
</head>
