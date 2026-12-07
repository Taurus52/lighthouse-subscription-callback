# HTTP Callback для Lighthouse

Пакет добавляет в [Lighthouse](https://lighthouse-php.com) 6 подписки по [HTTP Callback Protocol](https://www.apollographql.com/docs/graphos/routing/operations/subscriptions/callback-protocol). Роутер (Hive или Apollo) шлёт обычный POST на `/graphql`. Echo и Reverb для браузера не подменяются: если у канала нет callback-сессии, событие уходит в прежний broadcaster.

## Установка

```bash
composer require taurus52/lighthouse-subscription-callback
```

Сервис-провайдер подключается через auto-discovery. Нужен включённый `Nuwave\Lighthouse\Subscriptions\SubscriptionServiceProvider`.

Пакет сам не меняет драйвер рассылки. Один шаг в приложении:

```dotenv
LIGHTHOUSE_BROADCASTER=callback
```

`via` — драйвер для подписчиков без callback. Если переменная не задана, берётся текущий broadcaster (пока он ещё не `callback`), иначе `pusher`. На стенде федерации предыдущий драйвер — Reverb:

```dotenv
LIGHTHOUSE_CALLBACK_VIA=reverb
```

Маршруты авторизации копируются с `via`, поэтому браузерный канал остаётся. Сессии callback пишутся в cache store из `lighthouse.subscriptions.storage`, ключ — channel подписчика.

## Поведение

Запрос считается callback-подпиской, когда `Accept` содержит `application/json;callbackSpec=1.0` и в теле есть `extensions.subscription` (`callbackUrl`, `subscriptionId`, `verifier`, `heartbeatIntervalMs`).

До ответа роутеру уходит синхронный `check` с заголовком `subscription-protocol: callback/1.0`. Ответ не `204` — подписка не регистрируется, HTTP-статус `400`. Успех — обычный GraphQL-ответ `{ "data": null }`. Поле `extensions.lighthouse_subscriptions` роутеру не мешает.

Дальше broadcaster `callback` шлёт `next`, если для канала есть сессия. `404` на callback забывает сессию и подписчика. Когда Lighthouse снимает подписчика (`deleteSubscriber`, например webhook `channel_vacated`), уходит `complete`. Отдельного события «поток закончился» в ядре нет: если хук не вызвался, подписка гаснет по `404` или пропущенному heartbeat.

## Heartbeat

```bash
php artisan lighthouse-callback:heartbeat
```

Команда шлёт `check` сессиям, у которых прошёл `heartbeatIntervalMs` из запроса роутера. `0` отключает heartbeat. Повесьте команду на расписание не реже этого интервала.

## Проверки

```bash
composer test
composer pint
```

`composer test` печатает покрытие и пишет `build/junit.xml` и `build/clover.xml`. В CI те же команды; отчёты уходят артефактом `test-results` и в git не коммитятся. На `main` workflow обновляет только JSON бейджей ниже.

<!-- metrics:start -->
![tests](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/Taurus52/lighthouse-subscription-callback/main/.github/badges/tests.json&style=flat-square)
![coverage](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/Taurus52/lighthouse-subscription-callback/main/.github/badges/coverage.json&style=flat-square)
<!-- metrics:end -->
