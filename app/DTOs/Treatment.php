<?php

namespace App\DTOs;

use Carbon\Carbon;

class Treatment
{
    public function __construct(
        public string $date,
        public string $patient,
        public string $normalizedPatient,
        public float $amount,
        public ?string $site = null,
        public ?string $treatmentType = null,
        public string $source = 'excel',
        public ?string $rawPatient = null
    ) {}

    public function getGroupKey(): string
    {
        return $this->normalizedPatient . '|' . $this->date;
    }

    public static function fromExcelRow(array $row, string $normalizedPatient): self
    {
        $date = $row['Date'] ?? $row['date'] ?? null;

        if ($date instanceof \DateTime || $date instanceof Carbon) {
            $date = $date->format('Y-m-d');
        } elseif (is_numeric($date)) {
            $date = Carbon::createFromTimestamp(($date - 25569) * 86400)->format('Y-m-d');
        }

        return new self(
            date: $date,
            patient: $row['Patient'] ?? $row['patient'] ?? '',
            normalizedPatient: $normalizedPatient,
            amount: (float) ($row['CA (HT)'] ?? $row['CA HT'] ?? $row['ca_ht'] ?? 0),
            site: $row['Site'] ?? $row['site'] ?? null,
            treatmentType: $row['Nature du traitement'] ?? $row['nature_du_traitement'] ?? null,
            source: 'excel'
        );
    }

    public static function fromPdfRow(string $date, string $patient, string $normalizedPatient, float $amount): self
    {
        return new self(
            date: $date,
            patient: $patient,
            normalizedPatient: $normalizedPatient,
            amount: $amount,
            source: 'pdf'
        );
    }
}
