<?php

namespace App\Services\Erp;

use App\Exceptions\BusinessRuleException;
use Illuminate\Http\Client\Response;

// the ERP said no, or couldn't be reached: the message goes to the sync log / the screen (422 when it reaches a user)
class ErpException extends BusinessRuleException
{
    public function __construct(string $message, public readonly ?int $httpStatus = null)
    {
        parent::__construct($message, 422);
    }

    public static function from(Response $res): self
    {
        $message = mb_substr(is_string($m = $res->json('message')) ? $m : '', 0, 300);   // only the ERP's own message, capped

        return new self(match (true) {
            $res->status() === 403 => 'The ERP refused: '.($message ?: 'the client lacks a scope or permission').'. Check the API client in the ERP (scope pos:sync, role POS Sync).',
            $res->status() === 404 => $message ?: 'The ERP has no such record.',
            $res->status() === 429 => 'The ERP asked to slow down (rate limit). It will be retried.',
            $res->status() >= 500 => 'The ERP had an error ('.$res->status().'). It will be retried.',
            default => $message ?: 'The ERP answered '.$res->status().'.',
        }, $res->status());
    }
}
