<?php

namespace App\Services\Notifications;

class GatewayResponse
{
    public function __construct(
        public readonly bool $success,
        public readonly ?int $httpStatus,
        public readonly ?string $responseBody,
        public readonly ?string $errorMessage,
        public readonly array $payload = [],
        public readonly bool $isSkipped = false,
    ) {}

    public static function sent(?int $httpStatus, ?string $responseBody, array $payload = []): self
    {
        return new self(
            success: true,
            httpStatus: $httpStatus,
            responseBody: $responseBody,
            errorMessage: null,
            payload: $payload,
            isSkipped: false,
        );
    }

    public static function failed(?int $httpStatus, ?string $responseBody, string $errorMessage, array $payload = []): self
    {
        return new self(
            success: false,
            httpStatus: $httpStatus,
            responseBody: $responseBody,
            errorMessage: $errorMessage,
            payload: $payload,
            isSkipped: false,
        );
    }

    public static function skipped(string $reason, array $payload = []): self
    {
        return new self(
            success: false,
            httpStatus: null,
            responseBody: null,
            errorMessage: $reason,
            payload: $payload,
            isSkipped: true,
        );
    }
}
