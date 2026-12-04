<?php

namespace App\Services;

use App\DTOs\Treatment;
use Illuminate\Support\Collection;
use Smalot\PdfParser\Parser;

class PdfParser
{
    /** An amount as printed by the clinics: "550.00", "-100.00", "1 400.00". */
    private const AMOUNT = '-?\d+(?:[ \x{00A0}]\d{3})*[.,]\d{2}';

    public function __construct(
        private NameNormalizer $nameNormalizer
    ) {}

    public function parse(string $filePath): array
    {
        $parser = new Parser();
        $pdf = $parser->parseFile($filePath);
        $text = $pdf->getText();

        return [
            'clinic' => $this->detectClinic($text),
            'dateRange' => $this->extractDateRange($text),
        ] + $this->parseText($text);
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
                'start' => $this->formatDate($matches[1]),
                'end' => $this->formatDate($matches[2]),
            ];
        }

        return ['start' => null, 'end' => null];
    }

    /**
     * Extracts the treatments from the text of a statement.
     *
     * Besides the treatments, it returns what is needed to check that nothing
     * was silently dropped: the total printed on the statement, and every line
     * that looks like a sale but could not be understood.
     *
     * @return array{treatments: Collection<int, Treatment>, printedTotal: ?float, unparsedLines: string[]}
     */
    public function parseText(string $text): array
    {
        $treatments = collect();
        $unparsedLines = [];
        $printedTotal = null;

        foreach (preg_split('/\r?\n/', $text) as $line) {
            // Every sale (and the total) is printed as "<left columns>\t<right columns>".
            if (! str_contains($line, "\t")) {
                continue;
            }

            if (preg_match('/^\s*(' . self::AMOUNT . ')\t\s*' . self::AMOUNT . '\s*$/u', $line, $match)) {
                $printedTotal = $this->parseAmount($match[1]);

                continue;
            }

            $parsed = $this->parseLine($line);

            if ($parsed === null) {
                $unparsedLines[] = trim($line);

                continue;
            }

            if ($parsed['amount'] == 0) {
                continue;
            }

            $patientName = $this->nameNormalizer->extractNameFromPdf($parsed['patient']);

            $treatments->push(new Treatment(
                date: $parsed['date'],
                patient: $patientName,
                normalizedPatient: $this->nameNormalizer->normalize($patientName),
                amount: $parsed['amount'],
                source: 'pdf',
                rawPatient: $parsed['patient'],
            ));
        }

        return [
            'treatments' => $treatments,
            'printedTotal' => $printedTotal,
            'unparsedLines' => $unparsedLines,
        ];
    }

    /**
     * Parses one sale line, e.g. (Entourage, with a trailing quantity):
     *   "Filler Profhilo     750.00        750.00\t187.5025.00003.12.2025 Fact.23747 DUPONT Marie Gimel       1.00"
     * or (Laclinic, no quantity):
     *   "Bon cadeau anniversaire    -100.00       -100.00\t-25.0025.00019.11.2026 Fact.41557 DUPONT Marie Verbier"
     *
     * Left of the tab: article, unit price, turnover. Right of the tab: commission and
     * percentage glued to the date, the document reference ("Fact.123", "NC déb.4", ...),
     * then the patient name followed by the city.
     *
     * @return array{date: string, amount: float, patient: string}|null
     */
    private function parseLine(string $line): ?array
    {
        [$left, $right] = explode("\t", $line, 2);

        if (! preg_match('/\s{2,}(' . self::AMOUNT . ')\s*$/u', $left, $amountMatch)) {
            return null;
        }

        // The document reference is whatever sits between the date and the name and ends with its number.
        if (! preg_match('/^[-\d.,\s]*?(\d{1,2})\.(\d{2})\.(\d{4})\s+(\S.*?\d)\s+(\p{L}.*)$/u', $right, $match)) {
            return null;
        }

        [, $day, $month, $year, , $patient] = $match;

        if (! checkdate((int) $month, (int) $day, (int) $year)) {
            return null;
        }

        // Entourage appends the quantity ("       1.00") after the address.
        $patient = preg_replace('/\s{2,}-?\d+[.,]\d{2}\s*$/u', '', $patient);
        $patient = trim(preg_replace('/\s+/u', ' ', $patient));

        return [
            'date' => sprintf('%04d-%02d-%02d', $year, $month, $day),
            'amount' => $this->parseAmount($amountMatch[1]),
            'patient' => $patient,
        ];
    }

    private function formatDate(string $date): string
    {
        [$day, $month, $year] = explode('.', $date);

        return sprintf('%s-%s-%s', $year, $month, $day);
    }

    private function parseAmount(string $amount): float
    {
        $amount = preg_replace('/[\s\x{00A0}]+/u', '', $amount);
        $amount = str_replace(',', '.', $amount);

        return (float) $amount;
    }
}
