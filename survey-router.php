<?php

// This server handles public participation only.
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
if (in_array($path, ['/polls.css', '/polls.js', '/favicon.ico'], true)) {
    return false;
}
if ($path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!doctype html>
    <html lang="ru">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Опросы</title>
    <link rel="stylesheet" href="/polls.css">
    <body class="standalone survey-site">
        <main class="public-content">
            <div class="brand public-brand"><span class="brand-mark"><i></i><i></i><i></i></span> Опросы</div>
            <form class="card fields" id="open-survey">
                <h1>Пройти опрос</h1>
                <label>Код из короткой ссылки
                    <input name="code" pattern="[A-Za-z0-9_\-]{11}" maxlength="11" required autocomplete="off" spellcheck="false">
                </label>
                <button class="button">Открыть опрос</button>
            </form>
        </main>
        <script>
        document.querySelector('#open-survey').addEventListener('submit', event => {
            event.preventDefault();
            location.assign('/' + encodeURIComponent(event.currentTarget.elements.code.value));
        });
        </script>
    </body>
    </html>
    <?php
    return;
}
if (!preg_match('~^/[A-Za-z0-9_-]{11}(?:/thanks)?$~D', $path)) {
    http_response_code(404);
    exit('Страница не найдена');
}
require __DIR__.'/public/index.php';
