<?php

namespace App\Services;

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
            'likelyMatches' => [],
            'summary' => [
                'totalExcel' => $excelTreatments->count(),
                'totalPdf' => $pdfTreatments->count(),
                'uniqueExcelEntries' => count($excelGrouped),
                'uniquePdfEntries' => count($pdfGrouped),
                'excelTotal' => $excelTreatments->sum('amount'),
                'pdfTotal' => $pdfTreatments->sum('amount'),
            ],
        ];

        // Excel key => [PDF key, fuzzy?]. Each PDF entry is paired at most once. The passes go
        // from the most to the least certain rule, and each one runs over ALL entries before the
        // next starts, so an approximate match can never take the counterpart of an exact one.
        $pairs = [];
        $usedPdf = [];

        $passes = [
            // 1. Same name, same date.
            [false, fn (array $excel, array $pdf) => $excel['normalizedPatient'] === $pdf['normalizedPatient']],
            // 2. The statement prints "NAME Firstname City": it starts with the Excel name.
            [false, fn (array $excel, array $pdf) => $this->nameNormalizer->startsWithName($pdf['displayPatient'], $excel['patient'])],
            // 3. Typos, missing or extra middle names.
            [true, fn (array $excel, array $pdf) => $this->isFuzzyNameMatch($excel, $pdf)],
        ];

        // Longest names first, so "DUPONT Marie Claire" is paired before "DUPONT Marie".
        $excelKeys = array_keys($excelGrouped);
        usort($excelKeys, fn ($a, $b) => strlen($excelGrouped[$b]['normalizedPatient']) <=> strlen($excelGrouped[$a]['normalizedPatient']) ?: strcmp($a, $b));

        foreach ($passes as [$fuzzy, $rule]) {
            foreach ($excelKeys as $excelKey) {
                if (isset($pairs[$excelKey])) {
                    continue;
                }

                foreach ($pdfGrouped as $pdfKey => $pdfData) {
                    if (isset($usedPdf[$pdfKey]) || $pdfData['date'] !== $excelGrouped[$excelKey]['date']) {
                        continue;
                    }

                    if ($rule($excelGrouped[$excelKey], $pdfData)) {
                        $pairs[$excelKey] = [$pdfKey, $fuzzy];
                        $usedPdf[$pdfKey] = true;
                        break;
                    }
                }
            }
        }

        foreach ($excelGrouped as $excelKey => $excelData) {
            if (! isset($pairs[$excelKey])) {
                $results['missingFromClinic'][] = [
                    'date' => $excelData['date'],
                    'patient' => $excelData['patient'],
                    'amount' => $excelData['total'],
                    'treatments' => $excelData['treatments'],
                ];

                continue;
            }

            [$pdfKey, $fuzzy] = $pairs[$excelKey];
            $pdfData = $pdfGrouped[$pdfKey];

            $entry = [
                'date' => $excelData['date'],
                'patient' => $fuzzy
                    ? $excelData['patient'] . ' (fuzzy: ' . $pdfData['displayPatient'] . ')'
                    : $excelData['patient'],
                'excelAmount' => $excelData['total'],
                'pdfAmount' => $pdfData['total'],
                'excelTreatments' => $excelData['treatments'],
                'pdfTreatments' => $pdfData['treatments'],
            ];

            if ($fuzzy) {
                $entry['fuzzyMatch'] = true;
            }

            if ($this->sameAmount($excelData['total'], $pdfData['total'])) {
                $results['matches'][] = $entry;
            } else {
                $entry['difference'] = $pdfData['total'] - $excelData['total'];
                $results['amountMismatches'][] = $entry;
            }
        }

        foreach ($pdfGrouped as $pdfKey => $pdfData) {
            if (! isset($usedPdf[$pdfKey])) {
                $results['missingFromExcel'][] = [
                    'date' => $pdfData['date'],
                    'patient' => $pdfData['displayPatient'],
                    'amount' => $pdfData['total'],
                    'treatments' => $pdfData['treatments'],
                ];
            }
        }

        $results['likelyMatches'] = $this->suggestLikelyMatches($results['missingFromClinic'], $results['missingFromExcel']);

        $results['summary']['matchCount'] = count($results['matches']);
        $results['summary']['mismatchCount'] = count($results['amountMismatches']);
        $results['summary']['missingFromClinicCount'] = count($results['missingFromClinic']);
        $results['summary']['missingFromExcelCount'] = count($results['missingFromExcel']);
        $results['summary']['likelyMatchCount'] = count($results['likelyMatches']);

        $byDateThenPatient = fn ($a, $b) => $a['date'] <=> $b['date'] ?: $a['patient'] <=> $b['patient'];
        usort($results['matches'], $byDateThenPatient);
        usort($results['amountMismatches'], $byDateThenPatient);
        usort($results['missingFromClinic'], $byDateThenPatient);
        usort($results['missingFromExcel'], $byDateThenPatient);

        return $results;
    }

    /**
     * Pairs up leftovers that are probably the same visit recorded differently on each side.
     * These are only hints: the entries stay in the "missing" lists, annotated.
     *
     * Reasons, by decreasing confidence:
     *  - "name":   same date and same surname (e.g. the invoice was made out to a relative)
     *  - "date":   same patient on another date (e.g. invoiced the day after)
     *  - "amount": same date and same amount under a different name
     */
    private function suggestLikelyMatches(array &$missingFromClinic, array &$missingFromExcel): array
    {
        $candidates = [];

        foreach ($missingFromClinic as $excelIdx => $excel) {
            foreach ($missingFromExcel as $pdfIdx => $pdf) {
                $sameDate = $excel['date'] === $pdf['date'];
                $sameAmount = $this->sameAmount($excel['amount'], $pdf['amount']);

                if ($sameDate && $this->sameSurname($excel['patient'], $pdf['patient'])) {
                    $reason = 'name';
                    $score = 4;
                } elseif (! $sameDate && $this->isSamePatient($excel['patient'], $pdf['patient'])) {
                    $reason = 'date';
                    $score = 2;
                } elseif ($sameDate && $sameAmount) {
                    $reason = 'amount';
                    $score = 1;
                } else {
                    continue;
                }

                $candidates[] = [
                    'score' => $score + ($sameAmount ? 1 : 0),
                    'gap' => abs($excel['amount'] - $pdf['amount']),
                    'excelIdx' => $excelIdx,
                    'pdfIdx' => $pdfIdx,
                    'reason' => $reason,
                ];
            }
        }

        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']
            ?: $a['gap'] <=> $b['gap']
            ?: $a['excelIdx'] <=> $b['excelIdx']
            ?: $a['pdfIdx'] <=> $b['pdfIdx']);

        $likelyMatches = [];
        $usedExcel = [];
        $usedPdf = [];

        foreach ($candidates as $candidate) {
            ['excelIdx' => $excelIdx, 'pdfIdx' => $pdfIdx] = $candidate;

            if (isset($usedExcel[$excelIdx]) || isset($usedPdf[$pdfIdx])) {
                continue;
            }

            $usedExcel[$excelIdx] = $usedPdf[$pdfIdx] = true;

            $excel = $missingFromClinic[$excelIdx];
            $pdf = $missingFromExcel[$pdfIdx];

            $likelyMatches[] = [
                'reason' => $candidate['reason'],
                'excelDate' => $excel['date'],
                'pdfDate' => $pdf['date'],
                'excelPatient' => $excel['patient'],
                'pdfPatient' => $pdf['patient'],
                'excelAmount' => $excel['amount'],
                'pdfAmount' => $pdf['amount'],
                'difference' => $pdf['amount'] - $excel['amount'],
            ];

            $missingFromClinic[$excelIdx]['potentialMatch'] = $pdf['patient'];
            $missingFromExcel[$pdfIdx]['potentialMatch'] = $excel['patient'];
        }

        usort($likelyMatches, fn ($a, $b) => $a['excelDate'] <=> $b['excelDate'] ?: $a['excelPatient'] <=> $b['excelPatient']);

        return $likelyMatches;
    }

    private function groupTreatments(Collection $treatments): array
    {
        $grouped = [];

        foreach ($treatments as $treatment) {
            $key = $treatment->getGroupKey();

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'date' => $treatment->date,
                    'patient' => $treatment->patient,
                    // For the statement: the name with its city, exactly as printed.
                    'displayPatient' => $treatment->rawPatient ?? $treatment->patient,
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

    private function sameAmount(float|int $a, float|int $b): bool
    {
        return abs($a - $b) <= self::AMOUNT_TOLERANCE;
    }

    private function isFuzzyNameMatch(array $excel, array $pdf): bool
    {
        if ($this->nameNormalizer->match($excel['patient'], $pdf['patient'])) {
            return true;
        }

        // The city guess may be wrong: also compare against as many leading words as the Excel name has.
        $excelWords = explode(' ', $excel['normalizedPatient']);
        $pdfWords = explode(' ', $this->nameNormalizer->normalize($pdf['displayPatient']));
        $pdfLeadingName = implode(' ', array_slice($pdfWords, 0, count($excelWords)));

        return count($excelWords) >= 2
            && $pdfLeadingName !== $pdf['normalizedPatient']
            && $this->nameNormalizer->match($excel['patient'], $pdfLeadingName);
    }

    private function isSamePatient(string $excelName, string $pdfNameAndCity): bool
    {
        return $this->nameNormalizer->startsWithName($pdfNameAndCity, $excelName)
            || $this->nameNormalizer->match($excelName, $this->nameNormalizer->extractNameFromPdf($pdfNameAndCity));
    }

    /** Same first word; particles like "DE" or "VAN" need the following word to agree too. */
    private function sameSurname(string $a, string $b): bool
    {
        $wordsA = explode(' ', $this->nameNormalizer->normalize($a));
        $wordsB = explode(' ', $this->nameNormalizer->normalize($b));

        if ($wordsA[0] === '' || $wordsA[0] !== $wordsB[0]) {
            return false;
        }

        if (strlen($wordsA[0]) >= 4) {
            return true;
        }

        return isset($wordsA[1], $wordsB[1]) && $wordsA[1] === $wordsB[1];
    }
}
