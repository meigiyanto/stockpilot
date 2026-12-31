<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>
        @yield('title', 'StockPilot')
        - Inventory Management
    </title>
    <script>
        try {
            if (localStorage.getItem('stockpilot.sidebar.collapsed') === '1') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        } catch (e) {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 antialiased">
    @if (isset($tenant))
        <div class="min-h-screen md:flex">
            @include('layouts.partials.workspace-sidebar')
        </div>
    @else
        @yield('content')
    @endif
    @livewireScripts
</body>
</html>
