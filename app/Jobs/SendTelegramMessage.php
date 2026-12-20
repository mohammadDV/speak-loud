<?php

namespace App\Jobs;

use App\Services\Telegram\TelegramClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public string $chatId,
        public string $text,
    ) {
        $queue = config('services.telegram.queue', 'low');

        $this->onQueue(is_string($queue) && $queue !== '' ? $queue : 'low');
        $this->afterCommit();
    }

    public function handle(TelegramClient $client): void
    {
        try {
            $client->sendMessage($this->chatId, $this->text);
        } catch (Throwable $e) {
            $fallbackChatId = $this->fallbackChatId();

            if ($fallbackChatId === null) {
                throw $e;
            }

            $client->sendMessage(
                $fallbackChatId,
                "Error channel unavailable ({$this->chatId}).\n\n".$this->text,
            );
        }
    }

    private function fallbackChatId(): ?string
    {
        $errorChatId = config('services.telegram.error_chat_id');
        $notifChatId = config('services.telegram.notif_chat_id');

        if (! is_string($errorChatId) || $this->chatId !== $errorChatId) {
            return null;
        }

        if (! is_string($notifChatId) || $notifChatId === '' || $notifChatId === $this->chatId) {
            return null;
        }

        return $notifChatId;
    }
}
