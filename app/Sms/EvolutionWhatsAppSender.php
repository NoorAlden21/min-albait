<?php

namespace App\Sms;

use App\Contracts\SmsSender;
use App\Exceptions\OtpDeliveryException;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EvolutionWhatsAppSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        $baseUrl = rtrim((string) config('evolution.base_url'), '/');
        $apiKey = (string) config('evolution.api_key');
        $primary = trim((string) config('evolution.instance'));

        if ($baseUrl === '' || $apiKey === '' || $primary === '') {
            throw new OtpDeliveryException(503, 'otp_unavailable', 'خدمة التحقق غير متاحة.');
        }

        $number = PhoneNumber::forEvolution($phone);
        $last = new OtpDeliveryException(502, 'otp_send_failed', 'تعذر إرسال رمز التحقق.');

        foreach ($this->instances($primary) as $instance) {
            try {
                $response = Http::timeout((int) config('evolution.timeout'))
                    ->withHeaders(['apikey' => $apiKey])
                    ->acceptJson()
                    ->post($baseUrl.'/message/sendText/'.rawurlencode($instance), [
                        'number' => $number,
                        'text' => $message,
                    ]);
            } catch (ConnectionException $exception) {
                Log::warning('evolution.send_failed', [
                    'instance' => $instance,
                    'number' => $number,
                    'error' => $exception->getMessage(),
                ]);
                $last = new OtpDeliveryException(502, 'otp_send_failed', 'تعذر إرسال رمز التحقق.', $exception);

                continue;
            }

            if ($response->successful()) {
                return;
            }

            Log::warning('evolution.send_failed', [
                'instance' => $instance,
                'number' => $number,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            $last = new OtpDeliveryException(502, 'otp_send_failed', 'تعذر إرسال رمز التحقق.');
        }

        throw $last;
    }

    /**
     * @return list<string>
     */
    private function instances(string $primary): array
    {
        $names = array_merge([$primary], explode(',', (string) config('evolution.fallback')));
        $unique = [];

        foreach ($names as $name) {
            $name = trim($name);

            if ($name === '') {
                continue;
            }

            $unique[strtolower($name)] ??= $name;
        }

        return array_values($unique);
    }
}
