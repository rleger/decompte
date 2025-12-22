<?php

namespace App\Services;

use App\DTOs\Treatment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class ChunkReadFilter implements IReadFilter
{
    private int $startRow = 1;
    private int $endRow = 1;

    public function setRows(int $startRow, int $chunkSize): void
    {
        $this->startRow = $startRow;
        $this->endRow = $startRow + $chunkSize - 1;
    }

    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        if ($row == 1) {
            return true; // Always read headers
        }
        return ($row >= $this->startRow && $row <= $this->endRow);
    }
}

class ExcelParser
{
    private const CHUNK_SIZE = 1000;

    public function __construct(
        private NameNormalizer $nameNormalizer
    ) {}

    public function parse(string $filePath, ?string $filterSite = null, ?string $startDate = null, ?string $endDate = null): Collection
    {
        ini_set('memory_limit', '512M');

        $inputFileType = IOFactory::identify($filePath);
        $reader = IOFactory::createReader($inputFileType);
        $reader->setReadDataOnly(true);

        // First, get headers only
        $chunkFilter = new ChunkReadFilter();
        $chunkFilter->setRows(1, 1);
        $reader->setReadFilter($chunkFilter);
        $spreadsheet = $reader->load($filePath);

        // Try to find "Traitements" sheet, otherwise use active sheet
        $worksheet = $spreadsheet->getSheetByName('Traitements') ?? $spreadsheet->getActiveSheet();
        $sheetName = $worksheet->getTitle();
        $headers = $worksheet->toArray(null, true, true, true)[1] ?? [];
        $headers = array_map('trim', $headers);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        $hasSiteColumn = in_array('Site', $headers) || in_array('site', $headers);
        $treatments = collect();

        // Get total rows for the correct sheet
        $reader = IOFactory::createReader($inputFileType);
        $reader->setReadDataOnly(true);
        $worksheetInfo = $reader->listWorksheetInfo($filePath);

        // Find the correct sheet's row count
        $totalRows = $worksheetInfo[0]['totalRows'];
        foreach ($worksheetInfo as $info) {
            if ($info['worksheetName'] === $sheetName) {
                $totalRows = $info['totalRows'];
                break;
            }
        }

        // Process in chunks
        for ($startRow = 2; $startRow <= $totalRows; $startRow += self::CHUNK_SIZE) {
            $chunkFilter = new ChunkReadFilter();
            $chunkFilter->setRows($startRow, self::CHUNK_SIZE);

            $reader = IOFactory::createReader($inputFileType);
            $reader->setReadDataOnly(true);
            $reader->setReadFilter($chunkFilter);

            $spreadsheet = $reader->load($filePath);
            $worksheet = $spreadsheet->getSheetByName($sheetName) ?? $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray(null, true, true, true);

            // Remove header row from chunk (it's included due to filter)
            unset($rows[1]);

            foreach ($rows as $row) {
                if (empty($row)) {
                    continue;
                }

                $rowData = @array_combine($headers, $row);
                if ($rowData === false) {
                    continue;
                }

                // Handle different column names for patient
                $patient = $rowData['Patient'] ?? $rowData['patient'] ?? $rowData['Nom prénom'] ?? $rowData['Nom prenom'] ?? '';
                if (empty($patient)) {
                    continue;
                }

                // Handle different column names for amount
                $amount = (float) ($rowData['CA (HT)'] ?? $rowData['CA HT'] ?? $rowData['ca_ht'] ?? $rowData['Prix'] ?? $rowData['prix'] ?? 0);
                if ($amount == 0) {
                    continue;
                }

                if ($hasSiteColumn && $filterSite !== null) {
                    $rowSite = $rowData['Site'] ?? $rowData['site'] ?? '';
                    $rowSite = strtolower(trim($rowSite));

                    $filterSites = array_map('strtolower', array_map('trim', explode(',', $filterSite)));

                    if (!in_array($rowSite, $filterSites)) {
                        continue;
                    }
                }

                $date = $this->parseDate($rowData['Date'] ?? $rowData['date'] ?? null);

                if ($date === null) {
                    continue;
                }

                if ($startDate && $date < $startDate) {
                    continue;
                }
                if ($endDate && $date > $endDate) {
                    continue;
                }

                $normalizedPatient = $this->nameNormalizer->normalize($patient);

                // Handle different column names for treatment type
                $treatmentType = $rowData['Nature du traitement'] ?? $rowData['nature_du_traitement'] ?? $rowData['Traitement'] ?? $rowData['traitement'] ?? null;

                $treatments->push(new Treatment(
                    date: $date,
                    patient: $patient,
                    normalizedPatient: $normalizedPatient,
                    amount: $amount,
                    site: $rowData['Site'] ?? $rowData['site'] ?? null,
                    treatmentType: $treatmentType,
                    source: 'excel'
                ));
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet, $worksheet, $rows);
            gc_collect_cycles();
        }

        return $treatments;
    }

    private function parseDate($date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        if ($date instanceof \DateTime || $date instanceof Carbon) {
            return $date->format('Y-m-d');
        }

        if (is_numeric($date)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($date))->format('Y-m-d');
            } catch (\Exception $e) {
                return null;
            }
        }

        if (is_string($date)) {
            try {
                return Carbon::parse($date)->format('Y-m-d');
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }

    public function hasSiteColumn(string $filePath): bool
    {
        ini_set('memory_limit', '512M');

        $inputFileType = IOFactory::identify($filePath);
        $reader = IOFactory::createReader($inputFileType);
        $reader->setReadDataOnly(true);

        $chunkFilter = new ChunkReadFilter();
        $chunkFilter->setRows(1, 1);
        $reader->setReadFilter($chunkFilter);

        $spreadsheet = $reader->load($filePath);
        $worksheet = $spreadsheet->getSheetByName('Traitements') ?? $spreadsheet->getActiveSheet();
        $headers = $worksheet->toArray(null, true, true, true)[1] ?? [];

        $spreadsheet->disconnectWorksheets();

        return in_array('Site', $headers) || in_array('site', $headers);
    }
}
