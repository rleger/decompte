<?php

namespace App\Services;

class NameNormalizer
{
    private static array $accentMap = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ý' => 'y', 'ÿ' => 'y',
        'ñ' => 'n',
        'ç' => 'c',
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'Ý' => 'Y',
        'Ñ' => 'N',
        'Ç' => 'C',
    ];

    public function normalize(string $name): string
    {
        $name = strtr($name, self::$accentMap);
        $name = mb_strtoupper($name);
        $name = preg_replace('/\s+/', ' ', $name);
        $name = trim($name);

        return $name;
    }

    public function extractNameFromPdf(string $fullAddress): string
    {
        $parts = explode(' ', trim($fullAddress));

        if (count($parts) <= 2) {
            return $fullAddress;
        }

        array_pop($parts);

        return implode(' ', $parts);
    }

    public function match(string $excelName, string $pdfName): bool
    {
        $normalizedExcel = $this->normalize($excelName);
        $normalizedPdf = $this->normalize($pdfName);

        if ($normalizedExcel === $normalizedPdf) {
            return true;
        }

        if (str_starts_with($normalizedPdf, $normalizedExcel)) {
            return true;
        }

        if (str_starts_with($normalizedExcel, $normalizedPdf)) {
            return true;
        }

        // Check if all words from shorter name exist in longer name
        // e.g., "BINDSCHEDLER Nadine" matches "VAN OSTADE BINDSCHEDLER Nadine"
        $excelWords = explode(' ', $normalizedExcel);
        $pdfWords = explode(' ', $normalizedPdf);

        if (count($excelWords) >= 2 && count($pdfWords) >= 2) {
            $allExcelWordsInPdf = true;
            foreach ($excelWords as $word) {
                if (!in_array($word, $pdfWords)) {
                    $allExcelWordsInPdf = false;
                    break;
                }
            }
            if ($allExcelWordsInPdf) {
                return true;
            }

            $allPdfWordsInExcel = true;
            foreach ($pdfWords as $word) {
                if (!in_array($word, $excelWords)) {
                    $allPdfWordsInExcel = false;
                    break;
                }
            }
            if ($allPdfWordsInExcel) {
                return true;
            }
        }

        $distance = levenshtein($normalizedExcel, $normalizedPdf);
        $maxLength = max(strlen($normalizedExcel), strlen($normalizedPdf));

        if ($maxLength > 0 && ($distance / $maxLength) < 0.2) {
            return true;
        }

        return false;
    }

    public function findBestMatch(string $targetName, array $candidates): ?string
    {
        $normalizedTarget = $this->normalize($targetName);
        $bestMatch = null;
        $bestScore = PHP_INT_MAX;

        foreach ($candidates as $candidate) {
            $normalizedCandidate = $this->normalize($candidate);

            if ($normalizedTarget === $normalizedCandidate) {
                return $candidate;
            }

            if (str_starts_with($normalizedCandidate, $normalizedTarget) ||
                str_starts_with($normalizedTarget, $normalizedCandidate)) {
                $score = abs(strlen($normalizedTarget) - strlen($normalizedCandidate));
                if ($score < $bestScore) {
                    $bestScore = $score;
                    $bestMatch = $candidate;
                }
                continue;
            }

            $distance = levenshtein($normalizedTarget, $normalizedCandidate);
            if ($distance < $bestScore) {
                $bestScore = $distance;
                $bestMatch = $candidate;
            }
        }

        $maxLength = max(strlen($normalizedTarget), strlen($this->normalize($bestMatch ?? '')));
        if ($maxLength > 0 && ($bestScore / $maxLength) < 0.3) {
            return $bestMatch;
        }

        return null;
    }
}
