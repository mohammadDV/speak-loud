<?php

use App\Jobs\SendTelegramMessage;
use App\Services\Telegram\TelegramClient;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

test('error telegram job falls back to the notif chat when the error chat is missing', function () {
    config([
        'services.telegram.enabled' => true,
        'services.telegram.bot_token' => 'test-bot-token',
        'services.telegram.notif_chat_id' => '@speakloudmate_notif_notification',
        'services.telegram.error_chat_id' => '@speakloudmate_error_notificatio',
        'services.telegram.queue' => 'low',
    ]);

    Http::fake([
        'api.telegram.org/*' => function ($request) {
            if ($request['chat_id'] === '@speakloudmate_error_notificatio') {
                return Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400);
            }

            return Http::response(['ok' => true]);
        },
    ]);

    $job = new SendTelegramMessage('@speakloudmate_error_notificatio', 'Exception: TypeError');
    $job->handle(app(TelegramClient::class));

    Http::assertSent(function ($request): bool {
        return $request['chat_id'] === '@speakloudmate_error_notificatio';
    });

    Http::assertSent(function ($request): bool {
        return $request['chat_id'] === '@speakloudmate_notif_notification'
            && str_contains((string) $request['text'], 'Error channel unavailable (@speakloudmate_error_notificatio).')
            && str_contains((string) $request['text'], 'Exception: TypeError');
    });
});

test('notif telegram job does not fall back when the notif chat fails', function () {
    config([
        'services.telegram.enabled' => true,
        'services.telegram.bot_token' => 'test-bot-token',
        'services.telegram.notif_chat_id' => '@speakloudmate_notif_notification',
        'services.telegram.error_chat_id' => '@speakloudmate_error_notificatio',
        'services.telegram.queue' => 'low',
    ]);

    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400),
    ]);

    $job = new SendTelegramMessage('@speakloudmate_notif_notification', 'Hello');

    expect(fn () => $job->handle(app(TelegramClient::class)))
        ->toThrow(RequestException::class);
});

test('type errors are reported to telegram', function () {
    Bus::fake();

    config([
        'services.telegram.enabled' => true,
        'services.telegram.bot_token' => 'test-bot-token',
        'services.telegram.notif_chat_id' => '@notif',
        'services.telegram.error_chat_id' => '@error',
        'services.telegram.queue' => 'low',
    ]);

    report(new TypeError('Return value must be of type Illuminate\Support\Collection, __PHP_Incomplete_Class returned'));

    Bus::assertDispatched(SendTelegramMessage::class, function (SendTelegramMessage $job): bool {
        return $job->chatId === '@error'
            && str_contains($job->text, 'TypeError')
            && str_contains($job->text, '__PHP_Incomplete_Class');
    });
});
