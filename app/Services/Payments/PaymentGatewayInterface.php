<?php
declare(strict_types=1);
namespace App\Services\Payments;

interface PaymentGatewayInterface
{
    public function name(): string;

    /** @return array{ok:bool,error?:string,payment_id?:int,status?:string,message?:string,reference?:string} */
    public function initiate(array $payment, array $context = []): array;

    /** @return array{ok:bool,error?:string,status?:string} */
    public function confirm(array $payment, array $input = []): array;
}
