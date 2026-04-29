<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title inertia>Portal Cliente</title>
    <meta name="theme-color" content="#2563eb">
    <link rel="icon" type="image/png" sizes="32x32" href="/portal-cliente/assets/img/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/portal-cliente/assets/img/favicon-16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/portal-cliente/assets/img/apple-touch-icon-180.png">
    <link rel="manifest" href="/portal-cliente/manifest.json">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="font-inter bg-slate-50 text-slate-900 antialiased">
    @inertia
</body>
</html>
