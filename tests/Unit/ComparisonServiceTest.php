<?php

namespace Tests\Unit;

use App\DTOs\Treatment;
use App\Services\ComparisonService;
use App\Services\NameNormalizer;
use PHPUnit\Framework\TestCase;

class ComparisonServiceTest extends TestCase
{
    private NameNormalizer $names;

    protected function setUp(): void
    {
        $this->names = new NameNormalizer();
    }

    private function excel(string $date, string $patient, float $amount): Treatment
    {
        return new Treatment($date, $patient, $this->names->normalize($patient), $amount, source: 'excel');
    }

    /** $raw is what the statement prints: the name followed by the city. */
    private function pdf(string $date, string $raw, float $amount): Treatment
    {
        $name = $this->names->extractNameFromPdf($raw);

        return new Treatment($date, $name, $this->names->normalize($name), $amount, source: 'pdf', rawPatient: $raw);
    }

    private function compare(array $excel, array $pdf): array
    {
        return (new ComparisonService($this->names))->compare(collect($excel), collect($pdf));
    }

    public function test_identical_entries_match(): void
    {
        $r = $this->compare(
            [$this->excel('2026-11-04', 'DUPONT Marie', 550), $this->excel('2026-11-04', 'DUPONT Marie', -100)],
            [$this->pdf('2026-11-04', 'DUPONT Marie Lausanne', 550), $this->pdf('2026-11-04', 'DUPONT Marie Lausanne', -100)],
        );

        $this->assertCount(1, $r['matches']);
        $this->assertSame(450.0, (float) $r['matches'][0]['pdfAmount']);
        $this->assertArrayNotHasKey('fuzzyMatch', $r['matches'][0]);
        $this->assertSame([], $r['amountMismatches']);
        $this->assertSame([], $r['missingFromClinic']);
        $this->assertSame([], $r['missingFromExcel']);
    }

    public function test_multi_word_cities_and_missing_cities_still_match_exactly(): void
    {
        $r = $this->compare(
            [
                $this->excel('2026-11-04', 'DUPONT Marie', 650),
                $this->excel('2026-11-04', 'MEIER ROCHAT Florence', 550),
                $this->excel('2026-11-04', 'FAVRE-ROCHAT Magali', 700),
            ],
            [
                $this->pdf('2026-11-04', 'DUPONT Marie La Croix (Lutry)', 650),
                $this->pdf('2026-11-04', 'MEIER ROCHAT Florence', 550),
                $this->pdf('2026-11-04', 'FAVRE- ROCHAT Magali Sion', 700),
            ],
        );

        $this->assertCount(3, $r['matches']);
        foreach ($r['matches'] as $match) {
            $this->assertArrayNotHasKey('fuzzyMatch', $match);
        }
        $this->assertSame([], $r['missingFromExcel']);
    }

    public function test_same_surname_different_first_name_is_not_matched(): void
    {
        $r = $this->compare(
            [$this->excel('2026-11-04', 'MOREL Sam', 150)],
            [$this->pdf('2026-11-04', 'MOREL Nina Pully', 550)],
        );

        $this->assertSame([], $r['matches']);
        $this->assertSame([], $r['amountMismatches']);
        $this->assertCount(1, $r['missingFromClinic']);
        $this->assertCount(1, $r['missingFromExcel']);
    }

    public function test_a_typo_in_the_name_is_a_fuzzy_match(): void
    {
        $r = $this->compare(
            [$this->excel('2026-11-04', 'FONTANELLA Clara', 550)],
            [$this->pdf('2026-11-04', 'FONTANELA Clara Genève', 550)],
        );

        $this->assertCount(1, $r['matches']);
        $this->assertTrue($r['matches'][0]['fuzzyMatch']);
    }

    public function test_an_exact_match_is_never_stolen_by_an_earlier_fuzzy_match(): void
    {
        // "MARTIN Marie" has no counterpart; it must not grab "MARTIN Maria", which has an exact one.
        $r = $this->compare(
            [$this->excel('2026-11-04', 'MARTIN Marie', 550), $this->excel('2026-11-04', 'MARTIN Maria', 700)],
            [$this->pdf('2026-11-04', 'MARTIN Maria Lausanne', 700)],
        );

        $this->assertCount(1, $r['matches']);
        $this->assertSame('MARTIN Maria', $r['matches'][0]['patient']);
        $this->assertSame([], $r['amountMismatches']);
        $this->assertCount(1, $r['missingFromClinic']);
        $this->assertSame('MARTIN Marie', $r['missingFromClinic'][0]['patient']);
    }

    public function test_it_suggests_a_likely_match_for_same_day_same_surname_with_a_different_amount(): void
    {
        $r = $this->compare(
            [
                $this->excel('2026-11-11', 'BERNARD Camille', 1650),
                $this->excel('2026-11-12', 'BERNARD ROCHAT Julie', 650),
            ],
            [
                $this->pdf('2026-11-11', 'BERNARD ROCHAT Julie Lausanne', 1625),
                $this->pdf('2026-11-12', 'BERNARD ROCHAT Julie Lausanne', 650),
            ],
        );

        $this->assertCount(1, $r['matches']);
        $this->assertCount(1, $r['likelyMatches']);

        $likely = $r['likelyMatches'][0];
        $this->assertSame('BERNARD Camille', $likely['excelPatient']);
        $this->assertSame('BERNARD ROCHAT Julie Lausanne', $likely['pdfPatient']);
        $this->assertSame('2026-11-11', $likely['excelDate']);
        $this->assertSame('2026-11-11', $likely['pdfDate']);
        $this->assertSame(-25.0, (float) $likely['difference']);
        $this->assertSame('name', $likely['reason']);

        // Suggestions never hide anything: both entries stay listed as unmatched.
        $this->assertSame('BERNARD ROCHAT Julie Lausanne', $r['missingFromClinic'][0]['potentialMatch']);
        $this->assertSame('BERNARD Camille', $r['missingFromExcel'][0]['potentialMatch']);
    }

    public function test_it_suggests_a_likely_match_for_same_day_same_amount_with_a_different_name(): void
    {
        $r = $this->compare(
            [$this->excel('2026-11-11', 'DURAND Anne', 550)],
            [$this->pdf('2026-11-11', 'MEYER Anne Vevey', 550)],
        );

        $this->assertCount(1, $r['likelyMatches']);
        $this->assertSame('amount', $r['likelyMatches'][0]['reason']);
    }

    public function test_it_suggests_a_likely_match_for_the_same_patient_on_another_date(): void
    {
        $r = $this->compare(
            [$this->excel('2026-11-11', 'DURAND Anne', 550)],
            [$this->pdf('2026-11-12', 'DURAND Anne Vevey', 550)],
        );

        $this->assertSame([], $r['matches']);
        $this->assertCount(1, $r['likelyMatches']);
        $this->assertSame('date', $r['likelyMatches'][0]['reason']);
        $this->assertSame('2026-11-12', $r['likelyMatches'][0]['pdfDate']);
    }

    public function test_unrelated_leftovers_get_no_suggestion(): void
    {
        $r = $this->compare(
            [$this->excel('2026-11-18', 'KELLER Nina', 290)],
            [$this->pdf('2026-11-12', 'WEBER Sophie Belmont-Lausanne', -150)],
        );

        $this->assertSame([], $r['likelyMatches']);
        $this->assertArrayNotHasKey('potentialMatch', $r['missingFromClinic'][0]);
    }

    public function test_each_entry_is_suggested_at_most_once(): void
    {
        $r = $this->compare(
            [$this->excel('2026-11-11', 'DURAND Anne', 550), $this->excel('2026-11-11', 'DURAND Zoe', 550)],
            [$this->pdf('2026-11-11', 'DURAND Line Vevey', 550)],
        );

        $this->assertCount(1, $r['likelyMatches']);
    }
}
