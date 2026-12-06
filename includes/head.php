<?php
$pageTitle = $pageTitle ?? t('Villa Stankovic | Stay in Tivat, Montenegro');
$pageDescription = $pageDescription ?? t('Apartments and rooms in Tivat, Montenegro, close to the Adriatic coast and Porto Montenegro.');
?>
<!doctype html>
<html lang="<?= current_language() === 'cnr' ? 'cnr-Latn-ME' : 'en' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="#202935">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="favicon.ico" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="preload" href="assets/css/site.css" as="style">
    <link rel="stylesheet" href="assets/css/site.css">
</head>
