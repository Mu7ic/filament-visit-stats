# Статистика посещений для Filament без cookies

[![Tests](https://github.com/Mu7ic/filament-visit-stats/actions/workflows/tests.yml/badge.svg)](https://github.com/Mu7ic/filament-visit-stats/actions/workflows/tests.yml)
[![Latest version](https://img.shields.io/packagist/v/mu7ic/filament-visit-stats.svg)](https://packagist.org/packages/mu7ic/filament-visit-stats)
[![License](https://img.shields.io/github/license/Mu7ic/filament-visit-stats)](LICENSE)

[English version](README.en.md)

<p class="filament-hidden"><img src="https://raw.githubusercontent.com/Mu7ic/filament-visit-stats/main/art/cover.jpg" alt="Виджеты статистики посещений на главной панели Filament"></p>

Плагин для Filament 5, который считает посещаемость сайта своими силами и показывает её на главной
странице админки: посетителей и просмотры за сегодня, 7 и 30 дней, график по дням, популярные
страницы и источники переходов.

Плагин не ставит cookies, не хранит IP-адреса и не передаёт данные внешним сервисам. Поэтому для
него не нужен баннер согласия, а статистика остаётся у вас в базе.

Поддерживаются Filament 5, Laravel 12 и 13 и PHP 8.2 и новее.

## Чем отличается от других пакетов

- **Без персональных данных.** Хранятся только суммы за день: просмотры страницы, заходы из
  источника и анонимный хэш посетителя. Ключ хэша случайный и живёт одни сутки, поэтому хэш нельзя
  связать ни с человеком, ни с тем же посетителем на следующий день.
- **Роботы не попадают в статистику.** Отсекаются поисковые роботы, превью ссылок, мониторинги,
  скрипты, а также GoogleOther и prefetch-запросы браузера, которые не называют себя ботами.
  Роботов, которые выдают себя за браузер, отсекает [подтверждение скриптом](#роботы-под-видом-браузера).
- **Не замедляет сайт.** Просмотр записывается после отправки ответа, а ошибка счётчика не ломает
  страницу.
- **Готовые виджеты.** Один вызов `->plugin()` добавляет четыре виджета на главную панели.

## Установка

```bash
composer require mu7ic/filament-visit-stats
php artisan vendor:publish --tag=visit-stats-migrations
php artisan migrate
```

Подключите плагин к панели:

```php
use Mu7ic\FilamentVisitStats\VisitStatsPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(VisitStatsPlugin::make());
}
```

И добавьте middleware к публичным страницам, например в `bootstrap/app.php`:

```php
use Mu7ic\FilamentVisitStats\Http\Middleware\RecordVisit;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->web(append: [RecordVisit::class]);
})
```

Анонимные хэши посетителей нужны только для подсчёта уникальных посетителей. Удаляйте старые по
расписанию в `routes/console.php`:

```php
Schedule::command('visit-stats:prune')->daily();
```

## Что считается

Учитывается GET-запрос, который вернул HTML-страницу с кодом 200. Не учитываются:

- панели Filament и запросы Livewire;
- роботы, скрипты и prefetch-запросы браузера;
- ответы с ошибкой, RSS, карта сайта и другие не-HTML ответы;
- маршруты и пути из настроек `ignored_routes` и `ignored_paths`.

Свои посещения, например когда вы вошли в админку, можно исключить в `AppServiceProvider`:

```php
use Illuminate\Http\Request;
use Mu7ic\FilamentVisitStats\VisitTracker;

VisitTracker::ignoreRequestsUsing(fn (Request $request): bool => $request->user()?->is_admin === true);
```

## Роботы под видом браузера

Часть роботов называет себя обычным Chrome или Safari, поэтому по User-Agent их не отличить.
Пакет отсекает их в два приёма.

**Заголовки браузера.** Запрос считается, только если в нём есть заголовки, которые браузер
добавляет сам: `Accept-Language` и, на HTTPS, `Sec-Fetch-Mode: navigate` с
`Sec-Fetch-Dest: document`. Скрипты, которые подставили только имя браузера, их обычно не шлют.
Проверка включена по умолчанию и отключается настройкой `require_browser_headers`.

**Подтверждение скриптом.** Робот может скопировать и заголовки. Тогда включите режим `script`:
просмотр засчитывается, только когда посетитель прокрутил страницу, подвинул мышь, коснулся экрана
или нажал клавишу.

```dotenv
VISIT_STATS_CONFIRM=script
```

И добавьте директиву в общий шаблон перед `</body>`:

```blade
@visitStats
```

Директива выводит один тег `<script defer>` размером около килобайта. Скрипт не ставит cookies и
ничего не хранит в браузере. На страницах, которые не считаются (ошибки, админ, игнорируемые
маршруты), тег не выводится. Middleware `RecordVisit` в этом режиме ничего не записывает, убирать
его не нужно.

Особенности режима:

- посетитель, который открыл страницу и закрыл её, ничего не сделав, не считается. Чтобы считать и
  тех, кто просто читает первый экран, задайте `script.count_after_seconds`, например `15`;
- посетители с отключённым JavaScript не считаются;
- при Content Security Policy тег получает nonce из `Vite::useCspNonce()`. Адрес отправки
  `/visit-stats/view` находится на том же домене, поэтому `connect-src 'self'` достаточно;
- поисковые роботы видят сайт как обычно: режим влияет только на подсчёт.

## Настройки

```bash
php artisan vendor:publish --tag=visit-stats-config
```

| Параметр | По умолчанию | Назначение |
| --- | --- | --- |
| `timezone` | часовой пояс приложения | в каком поясе считать сутки, или `VISIT_STATS_TIMEZONE` |
| `confirm` | `server` | `server` считает просмотр при отдаче страницы, `script` ждёт подтверждения скриптом; или `VISIT_STATS_CONFIRM` |
| `require_browser_headers` | `true` | считать только запросы с заголовками браузера |
| `script.prefix` | `visit-stats` | префикс адресов скрипта и приёма подтверждений |
| `script.count_after_seconds` | `null` | через сколько секунд считать посетителя, который ничего не делает |
| `keep_visitor_days` | `90` | сколько дней хранить анонимные хэши |
| `tables` | `visit_stats_*` | имена таблиц |
| `ignored_routes`, `ignored_paths` | `[]` | шаблоны `Str::is()`, которые не считаются |
| `known_sources` | Yandex, Google, Telegram и др. | понятные названия для известных источников |
| `bot_pattern` | список роботов | регулярное выражение для User-Agent |

Подписи виджетов есть на русском и английском. Их можно изменить, опубликовав переводы:

```bash
php artisan vendor:publish --tag=visit-stats-translations
```

## За прокси

Уникальный посетитель считается по IP-адресу и браузеру. Если сайт работает за nginx,
балансировщиком или Cloudflare, настройте доверенные прокси, иначе все посетители будут выглядеть
как один.

## Разработка

```bash
composer install
composer test
composer analyse
composer format
```

## Автор

Пакет написан и поддерживается [Mu7ic](https://devfolio.su) — разработка на Laravel под ключ:
веб-приложения, админки и интеграции. Если нужна помощь с проектом, пишите через
[devfolio.su](https://devfolio.su/contact).

## Лицензия

MIT, подробнее в файле [LICENSE](LICENSE).
