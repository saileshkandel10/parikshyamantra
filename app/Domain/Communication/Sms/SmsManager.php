<?php
namespace App\Domain\Communication\Sms;
use Illuminate\Support\Facades\Log;
/** Resolves SMS_DRIVER=log|sparrow|aakash, gated by credentials. */
class SmsManager {
    public function driver(): SmsGateway {
        $name = (string) config('communication.sms.driver','log');
        $driver = match($name) {
            'sparrow' => new SparrowSmsDriver(),
            'aakash' => new AakashSmsDriver(),
            default => new LogSmsDriver(),
        };
        if ($name !== 'log' && !$driver->configured()) {
            Log::warning('SMS driver selected but credentials missing; falling back to log.', ['driver'=>$name]);
            return new LogSmsDriver();
        }
        return $driver;
    }
    public function send(string $phone, string $text): array { return $this->driver()->send($phone,$text); }
    public function status(): array {
        $name = (string) config('communication.sms.driver','log');
        $d = $this->driver();
        return ['configured_driver'=>$name,'active_provider'=>$d->provider(),
            'sparrow_configured'=>(new SparrowSmsDriver())->configured(),
            'aakash_configured'=>(new AakashSmsDriver())->configured()];
    }
}
