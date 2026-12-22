<?php

namespace App\Services;

use DomainException;

class VisitStateMachine
{
    public const STATUS_BOOKED           = 'BOOKED';
    public const STATUS_PENDING_BRIDGING = 'PENDING_BRIDGING';
    public const STATUS_CHECKED_IN       = 'CHECKED_IN';
    public const STATUS_DIPANGGIL        = 'DIPANGGIL';
    public const STATUS_SELESAI          = 'SELESAI';
    public const STATUS_BATAL            = 'BATAL';

    /**
     * Peta transisi status yang sah (Rel satu arah).
     */
    private const TRANSITIONS = [
        self::STATUS_BOOKED => [
            self::STATUS_CHECKED_IN,
            self::STATUS_PENDING_BRIDGING,
            self::STATUS_BATAL,
        ],
        self::STATUS_PENDING_BRIDGING => [
            self::STATUS_CHECKED_IN,
            self::STATUS_BATAL,
        ],
        self::STATUS_CHECKED_IN => [
            self::STATUS_DIPANGGIL,
            self::STATUS_BATAL,
        ],
        self::STATUS_DIPANGGIL => [
            self::STATUS_SELESAI,
        ],
        self::STATUS_SELESAI => [],
        self::STATUS_BATAL   => [],
    ];

    public static function canTransition(string $fromStatus, string $toStatus): bool
    {
        $from = strtoupper(trim($fromStatus));
        $to   = strtoupper(trim($toStatus));

        return isset(self::TRANSITIONS[$from]) && in_array($to, self::TRANSITIONS[$from], true);
    }

    public static function assertTransition(string $fromStatus, string $toStatus): void
    {
        $from = strtoupper(trim($fromStatus));
        $to   = strtoupper(trim($toStatus));

        if (! isset(self::TRANSITIONS[$from])) {
            throw new DomainException("Status asal '{$from}' tidak dikenali oleh sistem.");
        }

        if (! in_array($to, self::TRANSITIONS[$from], true)) {
            $allowed = empty(self::TRANSITIONS[$from])
                ? 'TIDAK ADA (status sudah final/terminal)'
                : implode(', ', self::TRANSITIONS[$from]);

            throw new DomainException(
                "Transisi status tidak diizinkan: {$from} -> {$to}. Tujuan yang sah dari {$from}: {$allowed}."
            );
        }
    }

    public static function allowedNext(string $currentStatus): array
    {
        $from = strtoupper(trim($currentStatus));
        return self::TRANSITIONS[$from] ?? [];
    }
}
