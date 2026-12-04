<?php

namespace App\Services;

use App\DTOs\Treatment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class HeaderRowFilter implements IReadFilter
{
    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        return $row == 1;
    }
}

class ExcelParser
{
    /** Sheets tried first, by name; any other sheet with the right columns is accepted after them. */
    private const PREFERRED_SHEETS = ['Traitements', 'Actes'];

    private const COLUMNS = [
        'date' => ['Date', 'date'],
        'patient' => ['Patient', 'patient', 'Nom prénom', 'Nom prenom'],
        'amount' => ['CA (HT)', 'CA HT', 'ca_ht', 'Prix', 'prix'],
        'site' => ['Site', 'site'],
        'type' => ['Nature du traitement', 'nature_du_traitement', 'Traitement', 'traitement'],
    ];

    private const REQUIRED_COLUMNS = ['date', 'patient', 'amount'];

    /** @var string[] */
    private array $warnings = [];

    public function __construct(
        private NameNormalizer $nameNormalizer
    ) {}

    /**
     * Rows of the last parsed file that name a patient but could not be used
     * (unreadable date or amount). They are worth showing: a silently skipped
     * row looks exactly like a treatment the clinic invented.
     *
     * @return string[]
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function parse(string $filePath, ?string $filterSite = null, ?string $startDate = null, ?string $endDate = null): Collection
    {
        ini_set('memory_limit', '512M');

        $this->warnings = [];

        [$sheetName, $columns] = $this->locateTreatments($filePath);

        // Only that sheet is loaded: the workbook's analysis sheets are large and irrelevant.
        $reader = $this->reader($filePath);
        $reader->setLoadSheetsOnly([$sheetName]);
        $spreadsheet = $reader->load($filePath);
        $worksheet = $spreadsheet->getSheetByName($sheetName);

        $filterSites = $filterSite !== null && isset($columns['site'])
            ? array_map(fn ($site) => mb_strtolower(trim($site)), explode(',', $filterSite))
            : null;

        $treatments = collect();
        $highestRow = $worksheet->getHighestDataRow();

        for ($row = 2; $row <= $highestRow; $row++) {
            $value = fn (string $field) => isset($columns[$field])
                ? $this->cellValue($worksheet, $columns[$field] . $row)
                : null;

            $patient = trim((string) $value('patient'));
            if ($patient === '') {
                continue;
            }

            $site = $value('site');
            if ($filterSites !== null && ! in_array(mb_strtolower(trim((string) $site)), $filterSites, true)) {
                continue;
            }

            $rawDate = $value('date');
            $date = $this->parseDate($rawDate);

            if ($date === null) {
                $this->warnings[] = sprintf('Ligne %d (%s): date illisible "%s".', $row, $patient, $this->describe($rawDate));

                continue;
            }

            if ($startDate && $date < $startDate) {
                continue;
            }
            if ($endDate && $date > $endDate) {
                continue;
            }

            $rawAmount = $value('amount');
            $amount = $this->parseAmount($rawAmount);

            if ($amount === null) {
                $this->warnings[] = sprintf('Ligne %d (%s, %s): montant illisible "%s".', $row, $patient, $date, $this->describe($rawAmount));

                continue;
            }

            if ($amount == 0) {
                continue;
            }

            $type = $value('type');

            $treatments->push(new Treatment(
                date: $date,
                patient: $patient,
                normalizedPatient: $this->nameNormalizer->normalize($patient),
                amount: $amount,
                site: $site !== null ? (string) $site : null,
                treatmentType: $type !== null ? (string) $type : null,
                source: 'excel'
            ));
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet, $worksheet);
        gc_collect_cycles();

        return $treatments;
    }

    public function hasSiteColumn(string $filePath): bool
    {
        ini_set('memory_limit', '512M');

        [, $columns] = $this->locateTreatments($filePath);

        return isset($columns['site']);
    }

    /**
     * Finds the sheet holding the treatments and where its columns are.
     *
     * The sheet is recognised by its header row, never by which tab happened to be
     * open when the workbook was last saved.
     *
     * @return array{0: string, 1: array<string, string>} sheet name, field => column letter
     */
    private function locateTreatments(string $filePath): array
    {
        $names = $this->reader($filePath)->listWorksheetNames($filePath);

        $preferred = array_values(array_intersect(self::PREFERRED_SHEETS, $names));
        $others = array_values(array_diff($names, $preferred));

        // The preferred sheets are checked on their own first: reading every sheet's header is slow.
        foreach (array_filter([$preferred, $others]) as $candidates) {
            $reader = $this->reader($filePath);
            $reader->setLoadSheetsOnly($candidates);
            $reader->setReadFilter(new HeaderRowFilter());
            $spreadsheet = $reader->load($filePath);

            foreach ($candidates as $name) {
                $columns = $this->mapColumns($spreadsheet->getSheetByName($name));

                if (! array_diff(self::REQUIRED_COLUMNS, array_keys($columns))) {
                    $spreadsheet->disconnectWorksheets();

                    return [$name, $columns];
                }
            }

            $spreadsheet->disconnectWorksheets();
        }

        throw new RuntimeException(
            'Aucune feuille du fichier Excel ne contient les colonnes attendues (Date, Patient, CA (HT)). Feuilles lues: ' . implode(', ', $names) . '.'
        );
    }

    /** @return array<string, string> field => column letter */
    private function mapColumns(?Worksheet $worksheet): array
    {
        if ($worksheet === null) {
            return [];
        }

        $headers = [];
        foreach ($worksheet->toArray(null, false, false, true)[1] ?? [] as $column => $header) {
            $header = trim((string) $header);
            if ($header !== '' && ! isset($headers[$header])) {
                $headers[$header] = $column;
            }
        }

        $columns = [];
        foreach (self::COLUMNS as $field => $aliases) {
            foreach ($aliases as $alias) {
                if (isset($headers[$alias])) {
                    $columns[$field] = $headers[$alias];
                    break;
                }
            }
        }

        return $columns;
    }

    private function reader(string $filePath): IReader
    {
        $reader = IOFactory::createReader(IOFactory::identify($filePath));
        $reader->setReadDataOnly(true);

        return $reader;
    }

    /**
     * For a formula, the result Excel itself computed and saved in the file. Recomputing it
     * here would be wrong whenever the formula reads cells that are not loaded (other sheets).
     */
    private function cellValue(Worksheet $worksheet, string $coordinate): mixed
    {
        if (! $worksheet->cellExists($coordinate)) {
            return null;
        }

        $cell = $worksheet->getCell($coordinate);

        if (! $cell->isFormula()) {
            return $cell->getValue();
        }

        return $cell->getOldCalculatedValue() ?? $this->calculate($cell);
    }

    private function calculate(Cell $cell): mixed
    {
        try {
            return $cell->getCalculatedValue();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return float|null null when the cell holds something that is not an amount */
    private function parseAmount(mixed $amount): ?float
    {
        if ($amount === null || $amount === '' || is_bool($amount)) {
            return 0.0;
        }

        if (is_int($amount) || is_float($amount)) {
            return (float) $amount;
        }

        $normalized = str_replace(',', '.', preg_replace('/[\s\x{00A0}\x{202F}\']+/u', '', trim((string) $amount)));

        if (in_array(strtoupper($normalized), ['TRUE', 'FALSE'], true)) {
            return 0.0;
        }

        return is_numeric($normalized) ? (float) $normalized : null;
    }

    private function parseDate(mixed $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        if (is_numeric($date)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $date))->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        if (! is_string($date)) {
            return null;
        }

        $date = trim($date);

        // Text dates are read the Swiss way (day first), never the American way.
        if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $date, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $date, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
        }

        return null;
    }

    private function describe(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
