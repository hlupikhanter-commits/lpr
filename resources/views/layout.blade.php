<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Опросы') · {{ request()->routeIs('public.*') ? 'Опросы' : 'Admin Polls' }}</title>
    <link rel="stylesheet" href="{{ asset('polls.css') }}">
    <script defer src="{{ asset('polls.js') }}"></script>
</head>
@php($adminPage = request()->is('admin', 'admin/*') && auth()->check())
<body class="{{ request()->routeIs('public.*') ? 'survey-site' : '' }} {{ $adminPage ? 'workspace' : 'standalone' }}">
@if($adminPage)
    <aside class="sidebar">
        <a class="brand" href="{{ route('admin') }}"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span> Admin Polls</a>
        <nav aria-label="Разделы админ-панели">
            <a @class(['selected' => request()->routeIs('admin', 'polls.*', 'links.*', 'responses.*') && !request()->routeIs('polls.trash')]) href="{{ route('polls.index') }}">Опросы</a>
            @can('manage-polls')
                <a @class(['selected' => request()->routeIs('categories.*')]) href="{{ route('categories.index') }}">Категории</a>
            @endcan
            <a @class(['selected' => request()->routeIs('polls.trash')]) href="{{ route('polls.trash') }}">Удалённые</a>
            <a @class(['selected' => request()->routeIs('audit.*')]) href="{{ route('audit.index') }}">Журнал действий</a>
            @can('manage-polls')
                <a @class(['selected' => request()->routeIs('tokens.*')]) href="{{ route('tokens.index') }}">API-токены</a>
            @endcan
        </nav>
        <div class="account">
            <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->login, 0, 1)) }}</span>
            <div><strong>{{ auth()->user()->login }}</strong><small>{{ auth()->user()->name }}</small></div>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="quiet">Выйти</button></form>
        </div>
    </aside>
@endif
<main id="main" class="{{ $adminPage ? 'content' : 'public-content' }}">
    @unless($adminPage)
        <div class="brand public-brand"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span> {{ request()->is('admin/*') ? 'Admin Polls' : 'Опросы' }}</div>
    @endunless
    @if(session('notice'))
        <div class="notice" role="status">{{ session('notice') }}
            @if(session('created_link'))
                @if(session('link_ready'))
                    <a target="_blank" rel="noopener noreferrer" href="{{ session('created_link') }}">{{ session('created_link') }}</a>
                @else
                    <span>{{ session('created_link') }}</span>
                @endif
            @endif
        </div>
    @endif
    @if(session('error')) <div class="notice error" role="alert">{{ session('error') }}</div> @endif
    @if($errors->any() && !request()->routeIs('login'))
        <div class="notice error" role="alert">
            @if(request()->routeIs('polls.create', 'polls.edit'))
                Проверьте отмеченные поля.
            @elseif(request()->routeIs('public.poll'))
                Проверьте ответы.
                @error('answers') <div>{{ $message }}</div> @enderror
                @error('form_token') <div>{{ $message }}</div> @enderror
            @else
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            @endif
        </div>
    @endif
    @yield('body')
</main>
</body>
</html>
