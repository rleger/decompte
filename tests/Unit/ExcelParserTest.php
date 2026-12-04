<?php

namespace Tests\Unit;

use App\Services\ExcelParser;
use App\Services\NameNormalizer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

class ExcelParserTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'file_exists'));
    }

    /** @param array<string, array<int, array>> $sheets sheet name => rows; the LAST sheet is left active */
    private function workbook(array $sheets): string
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        foreach ($sheets as $name => $rows) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($name);
            $sheet->fromArray($rows, null, 'A1', true);
        }

        $spreadsheet->setActiveSheetIndex(count($sheets) - 1);

        $path = tempnam(sys_get_temp_dir(), 'decompte') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $this->files[] = $path;

        return $path;
    }

    private function parser(): ExcelParser
    {
        return new ExcelParser(new NameNormalizer());
    }

    private function actes(array $rows): array
    {
        return array_merge([['Date', 'Site', 'Patient', 'Nature du traitement', 'CA (TTC)', 'CA (HT)']], $rows);
    }

    public function test_it_reads_the_treatments_sheet_even_when_another_sheet_is_active(): void
    {
        $path = $this->workbook([
            'Actes' => $this->actes([
                [46337, 'Entourage', 'DUPONT Marie', 'TOXINE', 550, 550],
                [46337, 'Laclinic', 'MEYER Anne', 'LASER', 350, 350],
                [46400, 'Entourage', 'DURAND Line', 'LASER', 350, 350],
            ]),
            'Analyse' => [['Année', 'Total'], [2026, 1250]],
        ]);

        $treatments = $this->parser()->parse($path, 'Entourage,TBS', '2026-11-01', '2026-11-30');

        $this->assertCount(1, $treatments);
        $this->assertSame('DUPONT Marie', $treatments[0]->patient);
        $this->assertSame('2026-11-11', $treatments[0]->date);
        $this->assertSame(550.0, $treatments[0]->amount);
        $this->assertSame('TOXINE', $treatments[0]->treatmentType);
        $this->assertTrue($this->parser()->hasSiteColumn($path));
    }

    public function test_formula_amounts_use_the_value_excel_displays(): void
    {
        // The amount depends on a rate stored in another sheet, like the real workbook.
        $path = $this->workbook([
            'Actes' => $this->actes([
                [46337, 'TBS', 'DUPONT Marie', 'TOXINE', 1000, '=IF(B2="TBS",E2-E2*Paramètres!$B$2,E2)'],
                [46337, 'Entourage', 'MEYER Anne', 'LASER', 350, '=IF(B3="TBS",E3-E3*Paramètres!$B$2,E3)'],
            ]),
            'Paramètres' => [['Clé', 'Valeur'], ['TVA', 0.08]],
        ]);

        $treatments = $this->parser()->parse($path, 'Entourage,TBS', '2026-11-01', '2026-11-30');

        $this->assertCount(2, $treatments);
        $this->assertEqualsWithDelta(920.0, $treatments[0]->amount, 0.001);
        $this->assertEqualsWithDelta(350.0, $treatments[1]->amount, 0.001);
    }

    public function test_it_reads_european_text_dates_and_ignores_empty_rows(): void
    {
        $path = $this->workbook([
            'Actes' => $this->actes([
                ['04.11.2026', 'Entourage', 'DUPONT Marie', 'TOXINE', 550, 550],
                ['05/11/2026', 'Entourage', 'MEYER Anne', 'LASER', 350, 350],
                [46337, 'Entourage', null, null, null, 0],
                [46337, 'Entourage', 'ZERO Amount', 'LASER', 0, 0],
            ]),
        ]);

        $parser = $this->parser();
        $treatments = $parser->parse($path, 'Entourage', '2026-11-01', '2026-11-30');

        $this->assertSame(['2026-11-04', '2026-11-05'], $treatments->pluck('date')->all());
        $this->assertSame([], $parser->warnings());
    }

    public function test_it_warns_about_rows_it_cannot_use(): void
    {
        $path = $this->workbook([
            'Actes' => $this->actes([
                ['bientôt', 'Entourage', 'DUPONT Marie', 'TOXINE', 550, 550],
                [46337, 'Entourage', 'MEYER Anne', 'LASER', 350, 'offert'],
                [46337, 'Entourage', 'DURAND Line', 'LASER', 350, 350],
            ]),
        ]);

        $parser = $this->parser();
        $treatments = $parser->parse($path, 'Entourage', '2026-11-01', '2026-11-30');

        $this->assertCount(1, $treatments);
        $this->assertCount(2, $parser->warnings());
        $this->assertStringContainsString('2', $parser->warnings()[0]);
        $this->assertStringContainsString('DUPONT Marie', $parser->warnings()[0]);
    }

    public function test_it_fails_loudly_when_no_sheet_holds_the_treatments(): void
    {
        $path = $this->workbook(['Analyse' => [['Année', 'Total'], [2026, 1250]]]);

        $this->expectException(\RuntimeException::class);

        $this->parser()->parse($path, null, '2026-11-01', '2026-11-30');
    }
}
