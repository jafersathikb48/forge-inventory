<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    public function sendMessage(?string $chatId, string $text): void
    {
        $token = $this->token();

        if (! $token || ! $chatId) {
            return;
        }

        try {
            Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);
        } catch (\Exception $e) {
            Log::error('Telegram API error: '.$e->getMessage());
        }
    }

    /**
     * Send a PDF report to Telegram.
     */
    public function sendDocument(?string $chatId, string $fileAbsolutePath, string $caption = ''): void
    {
        $token = $this->token();

        if (! $token || ! $chatId) {
            return;
        }

        if (! is_file($fileAbsolutePath)) {
            return;
        }

        try {
            Http::timeout(20)
                ->attach('document', file_get_contents($fileAbsolutePath), basename($fileAbsolutePath))
                ->post("https://api.telegram.org/bot{$token}/sendDocument", [
                    'chat_id' => $chatId,
                    'caption' => $caption,
                    'parse_mode' => 'HTML',
                ]);
        } catch (\Exception $e) {
            Log::error('Telegram API error: '.$e->getMessage());
        }
    }

    private function token(): ?string
    {
        return config('services.telegram.bot_token') ?: null;
    }
}
