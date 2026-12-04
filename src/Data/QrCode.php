<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Data;

final readonly class QrCode
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $qrString,
        public string $displayName,
        public string $status,
        public int $terminalId,
        public string $prn,
        public string $message,
        public string $terminalName,
        public string $webSocketId,
        public string $location,
        public string $panNumber,
        public string $referenceLabel,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?string $referenceLabel = null): self
    {
        return new self(
            qrString: (string) ($data['qrString'] ?? ''),
            displayName: (string) ($data['qrDisplayName'] ?? ''),
            status: (string) ($data['status'] ?? ''),
            terminalId: (int) ($data['terminalId'] ?? 0),
            prn: (string) ($data['prn'] ?? ''),
            message: (string) ($data['qrMessage'] ?? ''),
            terminalName: (string) ($data['terminalName'] ?? ''),
            webSocketId: (string) ($data['websocketId'] ?? $data['webSocketId'] ?? ''),
            location: (string) ($data['location'] ?? ''),
            panNumber: (string) ($data['fonepayPanNumber'] ?? $data['fonePayPanNumber'] ?? ''),
            referenceLabel: (string) ($data['referenceLabel'] ?? $referenceLabel ?? ''),
            raw: $data,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'qrString' => $this->qrString,
            'qrDisplayName' => $this->displayName,
            'status' => $this->status,
            'terminalId' => $this->terminalId,
            'prn' => $this->prn,
            'qrMessage' => $this->message,
            'terminalName' => $this->terminalName,
            'websocketId' => $this->webSocketId,
            'location' => $this->location,
            'fonepayPanNumber' => $this->panNumber,
            'referenceLabel' => $this->referenceLabel,
        ];
    }
}
