<?php

namespace Tests\Unit;

use App\Services\NameNormalizer;
use App\Services\PdfParser;
use PHPUnit\Framework\TestCase;

class PdfParserTest extends TestCase
{
    private function extract(string $text): array
    {
        return (new PdfParser(new NameNormalizer()))->parseText($text);
    }

    public function test_it_parses_entourage_invoice_lines(): void
    {
        $result = $this->extract(
            "Toxine botulique 2 zones     550.00        550.00\t137.5025.00018.11.2026 Fact.27516 DUPONT Marie Lausanne       1.00"
        );

        $treatments = $result['treatments'];
        $this->assertCount(1, $treatments);
        $this->assertSame('2026-11-18', $treatments[0]->date);
        $this->assertSame('DUPONT Marie', $treatments[0]->patient);
        $this->assertSame('DUPONT Marie Lausanne', $treatments[0]->rawPatient);
        $this->assertSame(550.0, $treatments[0]->amount);
        $this->assertSame([], $result['unparsedLines']);
    }

    public function test_it_parses_laclinic_lines_without_quantity(): void
    {
        $result = $this->extract(
            "Inj. toxine botulinique (haut    700.00        700.00\t175.0025.00004.12.2025 Fact.33597 DUPONT Marie-Josee Penthaz"
        );

        $this->assertCount(1, $result['treatments']);
        $this->assertSame('2025-12-04', $result['treatments'][0]->date);
        $this->assertSame('DUPONT Marie-Josee', $result['treatments'][0]->patient);
        $this->assertSame(700.0, $result['treatments'][0]->amount);
    }

    public function test_it_parses_credit_note_lines(): void
    {
        // Credit notes ("NC déb.4") carry a document reference other than "Fact.".
        $result = $this->extract(
            "Consultation médicale     150.00       -150.00\t-37.5025.00012.11.2026 NC déb.4 DUPONT Marie Belmont-Lausanne      -1.00"
        );

        $this->assertCount(1, $result['treatments']);
        $this->assertSame('2026-11-12', $result['treatments'][0]->date);
        $this->assertSame('DUPONT Marie', $result['treatments'][0]->patient);
        $this->assertSame(-150.0, $result['treatments'][0]->amount);
    }

    public function test_it_parses_discount_lines_with_a_negative_unit_price(): void
    {
        // Laclinic prints gift vouchers with a negative price AND a negative amount.
        $result = $this->extract(
            "Bon cadeau anniversaire    -100.00       -100.00\t-25.0025.00019.11.2026 Fact.41557 DUPONT Marie Verbier"
        );

        $this->assertCount(1, $result['treatments']);
        $this->assertSame(-100.0, $result['treatments'][0]->amount);
    }

    public function test_it_parses_amounts_and_commissions_above_one_thousand(): void
    {
        $result = $this->extract(
            "Fils tenseur visage   4 200.00      4 200.00\t1 050.0025.00012.11.2026 Fact.27472 DUPONT Marie Marnand       1.00"
        );

        $this->assertCount(1, $result['treatments']);
        $this->assertSame(4200.0, $result['treatments'][0]->amount);
        $this->assertSame('2026-11-12', $result['treatments'][0]->date);
        $this->assertSame('DUPONT Marie Marnand', $result['treatments'][0]->rawPatient);
    }

    public function test_zero_amount_lines_are_recognised_but_ignored(): void
    {
        $result = $this->extract(
            "Consultation (médecine     150.00          0.00\t0.0006.11.2026 Fact.41483 DUPONT Marie Ollon VD"
        );

        $this->assertCount(0, $result['treatments']);
        $this->assertSame([], $result['unparsedLines']);
    }

    public function test_it_reads_the_printed_total_and_ignores_headers(): void
    {
        $result = $this->extract(implode("\n", [
            'ENTOURAGE MEDICAL  ESTHETIC SOLUTIONS SA Détail du chiffre d\'affaires',
            '01.11.2026 - 30.11.2026',
            "Toxine botulique 2 zones     550.00        550.00\t137.5025.00018.11.2026 Fact.27516 DUPONT Marie Lausanne       1.00",
            "     31 645.00\t7 911.25",
            'Page 203.12.2026 09:50',
        ]));

        $this->assertSame(31645.0, $result['printedTotal']);
        $this->assertSame([], $result['unparsedLines']);
    }

    public function test_it_reports_data_lines_it_cannot_parse(): void
    {
        $line = "Article bizarre 550.00 xx\t137.5025.00018.11.2026 ??? DUPONT Marie Lausanne";
        $result = $this->extract($line);

        $this->assertCount(0, $result['treatments']);
        $this->assertSame([$line], $result['unparsedLines']);
    }
}
