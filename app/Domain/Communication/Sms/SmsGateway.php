<?php
namespace App\Domain\Communication\Sms;
interface SmsGateway {
    /** @return array{ok:bool,provider:string,status:string,response:?string} */
    public function send(string $phone, string $text): array;
    public function provider(): string;
    public function configured(): bool;
}
