<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Administrator sign in · CG Studio Admin</title>
    @vite(['resources/css/admin.css'])
    @livewireStyles
</head>
{{-- Admin Panel sign-in: same palette and brand block as the Admin Panel shell, without the navigation. --}}
<body class="adm-auth">
<main class="adm-auth-box">
    <div class="brand"><div class="logo">CG</div><div><strong>CG Studio</strong><small>ADMINISTRATION · V1.40</small></div></div>
    {{ $slot }}
    <div class="foot">CGFILMS DIGIVISUALS INC. · Separate administrative backend · Every sign-in is recorded in the audit trail</div>
</main>
@livewireScripts
</body>
</html>
