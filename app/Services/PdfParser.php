<?php

namespace App\Services;

use App\DTOs\Treatment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Smalot\PdfParser\Parser;

class PdfParser
{
    public function __construct(
        private NameNormalizer $nameNormalizer
    ) {}

    public function parse(string $filePath): array
    {
        $parser = new Parser();
        $pdf = $parser->parseFile($filePath);
        $text = $pdf->getText();

        $clinic = $this->detectClinic($text);
        $dateRange = $this->extractDateRange($text);
        $treatments = $this->extractTreatments($text);

        return [
            'clinic' => $clinic,
            'dateRange' => $dateRange,
            'treatments' => $treatments,
        ];
    }

    public function parseStructured(string $filePath): array
    {
        return $this->parse($filePath);
    }

    public function detectClinic(string $text): string
    {
        if (stripos($text, 'ENTOURAGE') !== false) {
            return 'entourage';
        }

        if (stripos($text, 'LACLINIC') !== false) {
            return 'laclinic';
        }

        return 'unknown';
    }

    private function extractDateRange(string $text): array
    {
        if (preg_match('/(\d{2}\.\d{2}\.\d{4})\s*-\s*(\d{2}\.\d{2}\.\d{4})/', $text, $matches)) {
            return [
                'start' => $this->parseDate($matches[1]),
                'end' => $this->parseDate($matches[2]),
            ];
        }

        return ['start' => null, 'end' => null];
    }

    private function extractTreatments(string $text): Collection
    {
        $treatments = collect();
        $lines = preg_split('/\r?\n/', $text);

        foreach ($lines as $line) {
            $line = trim($line);

            if (empty($line)) {
                continue;
            }

            // Pattern for Entourage format (with quantity at end):
            // "Filler Profhilo Structura     750.00        750.00\t187.5025.00003.12.2025 Fact.23747 LAPP Jacqueline Gimel       1.00"
            $patternEntourage = '/^.+?\s{2,}[\d\s]+[.,]\d{2}\s{2,}(-?[\d\s]+[.,]\d{2})\t-?\d+[.,]\d{2}\d{2}[.,]\d{3}(\d{2}\.\d{2}\.\d{4})\s+Fact\.?(\d+)\s+(.+?)\s{2,}-?[\d.,]+$/u';

            // Pattern for Laclinic format (no quantity at end, 3 decimal percentage):
            // "Inj. toxine botulinique (haut    700.00        700.00\t175.0025.00004.12.2025 Fact.33597 BÉLANGER Marie-Josee Penthaz"
            $patternLaclinic = '/^.+?\s{2,}[\d\s]+[.,]\d{2}\s{2,}(-?[\d\s]+[.,]\d{2})\t-?\d+[.,]\d{2}\d{2}[.,]\d{3}(\d{2}\.\d{2}\.\d{4})\s+Fact\.?(\d+)\s+(.+?)$/u';

            // Pattern for Laclinic format with 4 decimal percentage and 1-2 digit day:
            // "BBL Visage + YAG     750.00        750.00\t225.0030.00002.12.2025 Fact.33571 DOUTAZ Rose Bulle"
            // Also handles amounts with spaces like "3 500.00" and "1 050.00"
            // Uses .+? (non-greedy) to avoid eating into the date digits
            $patternLaclinic2 = '/^.+?\s{2,}[\d\s]+[.,]\d{2}\s{2,}(-?[\d\s]+[.,]\d{2})\t.+?(\d{1,2}\.\d{2}\.\d{4})\s+Fact\.?(\d+)\s+(.+?)$/u';

            $match = null;
            if (preg_match($patternEntourage, $line, $match)) {
                $patientWithCity = trim($match[4]);
            } elseif (preg_match($patternLaclinic, $line, $match)) {
                $patientWithCity = trim($match[4]);
            } elseif (preg_match($patternLaclinic2, $line, $match)) {
                $patientWithCity = trim($match[4]);
            } else {
                continue;
            }

            $chiffreAffaires = $this->parseAmount($match[1]);

            // Skip zero amounts
            if ($chiffreAffaires == 0) {
                continue;
            }

            $date = $this->parseDate($match[2]);
            $patientName = $this->nameNormalizer->extractNameFromPdf($patientWithCity);
            $normalizedPatient = $this->nameNormalizer->normalize($patientName);

            $treatments->push(new Treatment(
                date: $date,
                patient: $patientName,
                normalizedPatient: $normalizedPatient,
                amount: $chiffreAffaires,
                source: 'pdf'
            ));
        }

        return $treatments;
    }

    private function parseDate(string $date): string
    {
        $parts = explode('.', $date);
        if (count($parts) === 3) {
            return sprintf('%s-%s-%s', $parts[2], $parts[1], $parts[0]);
        }

        return Carbon::parse($date)->format('Y-m-d');
    }

    private function parseAmount(string $amount): float
    {
        $amount = preg_replace('/\s+/', '', $amount);
        $amount = str_replace(',', '.', $amount);

        return (float) $amount;
    }
}
