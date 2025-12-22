<?php

namespace App\Services;

use App\DTOs\Treatment;
use Illuminate\Support\Collection;

class ComparisonService
{
    private const AMOUNT_TOLERANCE = 0.01;

    public function __construct(
        private NameNormalizer $nameNormalizer
    ) {}

    public function compare(Collection $excelTreatments, Collection $pdfTreatments): array
    {
        $excelGrouped = $this->groupTreatments($excelTreatments);
        $pdfGrouped = $this->groupTreatments($pdfTreatments);

        $results = [
            'matches' => [],
            'amountMismatches' => [],
            'missingFromClinic' => [],
            'missingFromExcel' => [],
            'summary' => [
                'totalExcel' => $excelTreatments->count(),
                'totalPdf' => $pdfTreatments->count(),
                'uniqueExcelEntries' => count($excelGrouped),
                'uniquePdfEntries' => count($pdfGrouped),
                'excelTotal' => $excelTreatments->sum('amount'),
                'pdfTotal' => $pdfTreatments->sum('amount'),
            ],
        ];

        $matchedPdfKeys = [];

        foreach ($excelGrouped as $key => $excelData) {
            $matched = false;

            if (isset($pdfGrouped[$key])) {
                $pdfData = $pdfGrouped[$key];
                $matchedPdfKeys[] = $key;
                $matched = true;

                if (abs($excelData['total'] - $pdfData['total']) <= self::AMOUNT_TOLERANCE) {
                    $results['matches'][] = [
                        'date' => $excelData['date'],
                        'patient' => $excelData['patient'],
                        'excelAmount' => $excelData['total'],
                        'pdfAmount' => $pdfData['total'],
                        'excelTreatments' => $excelData['treatments'],
                        'pdfTreatments' => $pdfData['treatments'],
                    ];
                } else {
                    $results['amountMismatches'][] = [
                        'date' => $excelData['date'],
                        'patient' => $excelData['patient'],
                        'excelAmount' => $excelData['total'],
                        'pdfAmount' => $pdfData['total'],
                        'difference' => $pdfData['total'] - $excelData['total'],
                        'excelTreatments' => $excelData['treatments'],
                        'pdfTreatments' => $pdfData['treatments'],
                    ];
                }
            }

            if (!$matched) {
                $fuzzyMatch = $this->findFuzzyMatch($excelData, $pdfGrouped, $matchedPdfKeys);

                if ($fuzzyMatch) {
                    $matchedPdfKeys[] = $fuzzyMatch['key'];

                    if (abs($excelData['total'] - $fuzzyMatch['data']['total']) <= self::AMOUNT_TOLERANCE) {
                        $results['matches'][] = [
                            'date' => $excelData['date'],
                            'patient' => $excelData['patient'] . ' (fuzzy: ' . $fuzzyMatch['data']['patient'] . ')',
                            'excelAmount' => $excelData['total'],
                            'pdfAmount' => $fuzzyMatch['data']['total'],
                            'excelTreatments' => $excelData['treatments'],
                            'pdfTreatments' => $fuzzyMatch['data']['treatments'],
                            'fuzzyMatch' => true,
                        ];
                    } else {
                        $results['amountMismatches'][] = [
                            'date' => $excelData['date'],
                            'patient' => $excelData['patient'] . ' (fuzzy: ' . $fuzzyMatch['data']['patient'] . ')',
                            'excelAmount' => $excelData['total'],
                            'pdfAmount' => $fuzzyMatch['data']['total'],
                            'difference' => $fuzzyMatch['data']['total'] - $excelData['total'],
                            'excelTreatments' => $excelData['treatments'],
                            'pdfTreatments' => $fuzzyMatch['data']['treatments'],
                            'fuzzyMatch' => true,
                        ];
                    }
                } else {
                    $results['missingFromClinic'][] = [
                        'date' => $excelData['date'],
                        'patient' => $excelData['patient'],
                        'amount' => $excelData['total'],
                        'treatments' => $excelData['treatments'],
                    ];
                }
            }
        }

        foreach ($pdfGrouped as $key => $pdfData) {
            if (!in_array($key, $matchedPdfKeys)) {
                $results['missingFromExcel'][] = [
                    'date' => $pdfData['date'],
                    'patient' => $pdfData['patient'],
                    'amount' => $pdfData['total'],
                    'treatments' => $pdfData['treatments'],
                ];
            }
        }

        // Detect potential name discrepancies (same date + amount in both missing lists)
        $results['potentialNameDiscrepancies'] = [];
        foreach ($results['missingFromClinic'] as $clinicIdx => &$clinicEntry) {
            foreach ($results['missingFromExcel'] as $excelIdx => &$excelEntry) {
                if ($clinicEntry['date'] === $excelEntry['date'] &&
                    abs($clinicEntry['amount'] - $excelEntry['amount']) <= self::AMOUNT_TOLERANCE) {
                    $results['potentialNameDiscrepancies'][] = [
                        'date' => $clinicEntry['date'],
                        'excelPatient' => $clinicEntry['patient'],
                        'pdfPatient' => $excelEntry['patient'],
                        'amount' => $clinicEntry['amount'],
                    ];
                    $clinicEntry['potentialMatch'] = $excelEntry['patient'];
                    $excelEntry['potentialMatch'] = $clinicEntry['patient'];
                }
            }
        }
        unset($clinicEntry, $excelEntry);

        $results['summary']['matchCount'] = count($results['matches']);
        $results['summary']['mismatchCount'] = count($results['amountMismatches']);
        $results['summary']['missingFromClinicCount'] = count($results['missingFromClinic']);
        $results['summary']['missingFromExcelCount'] = count($results['missingFromExcel']);
        $results['summary']['potentialNameDiscrepancyCount'] = count($results['potentialNameDiscrepancies']);

        usort($results['matches'], fn($a, $b) => $a['date'] <=> $b['date'] ?: $a['patient'] <=> $b['patient']);
        usort($results['amountMismatches'], fn($a, $b) => $a['date'] <=> $b['date'] ?: $a['patient'] <=> $b['patient']);
        usort($results['missingFromClinic'], fn($a, $b) => $a['date'] <=> $b['date'] ?: $a['patient'] <=> $b['patient']);
        usort($results['missingFromExcel'], fn($a, $b) => $a['date'] <=> $b['date'] ?: $a['patient'] <=> $b['patient']);

        return $results;
    }

    private function groupTreatments(Collection $treatments): array
    {
        $grouped = [];

        foreach ($treatments as $treatment) {
            $key = $treatment->getGroupKey();

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'date' => $treatment->date,
                    'patient' => $treatment->patient,
                    'normalizedPatient' => $treatment->normalizedPatient,
                    'total' => 0,
                    'treatments' => [],
                ];
            }

            $grouped[$key]['total'] += $treatment->amount;
            $grouped[$key]['treatments'][] = [
                'type' => $treatment->treatmentType,
                'amount' => $treatment->amount,
            ];
        }

        return $grouped;
    }

    private function findFuzzyMatch(array $excelData, array $pdfGrouped, array $excludeKeys): ?array
    {
        foreach ($pdfGrouped as $key => $pdfData) {
            if (in_array($key, $excludeKeys)) {
                continue;
            }

            if ($excelData['date'] !== $pdfData['date']) {
                continue;
            }

            if ($this->nameNormalizer->match($excelData['patient'], $pdfData['patient'])) {
                return ['key' => $key, 'data' => $pdfData];
            }
        }

        return null;
    }
}
