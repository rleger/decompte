<?php

namespace App\Http\Controllers;

use App\Services\ComparisonService;
use App\Services\ExcelParser;
use App\Services\PdfParser;
use Illuminate\Http\Request;

class CompareController extends Controller
{
    public function __construct(
        private ExcelParser $excelParser,
        private PdfParser $pdfParser,
        private ComparisonService $comparisonService
    ) {}

    public function index()
    {
        return view('compare');
    }

    public function compare(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls',
            'pdf_file' => 'required|file|mimes:pdf',
        ]);

        $excelPath = $request->file('excel_file')->store('temp');
        $pdfPath = $request->file('pdf_file')->store('temp');

        $fullExcelPath = storage_path('app/private/' . $excelPath);
        $fullPdfPath = storage_path('app/private/' . $pdfPath);

        try {
            $pdfData = $this->pdfParser->parseStructured($fullPdfPath);

            $clinic = $pdfData['clinic'];
            $dateRange = $pdfData['dateRange'];
            $pdfTreatments = $pdfData['treatments'];

            $filterSite = null;
            if ($clinic === 'entourage') {
                $filterSite = 'Entourage,TBS';
            } elseif ($clinic === 'laclinic') {
                $filterSite = 'Laclinic';
            }

            $hasSiteColumn = $this->excelParser->hasSiteColumn($fullExcelPath);

            $excelTreatments = $this->excelParser->parse(
                $fullExcelPath,
                $hasSiteColumn ? $filterSite : null,
                $dateRange['start'],
                $dateRange['end']
            );

            $results = $this->comparisonService->compare($excelTreatments, $pdfTreatments);

            $results['summary']['pdfPrintedTotal'] = $pdfData['printedTotal'];

            $results['meta'] = [
                'clinic' => $clinic,
                'dateRange' => $dateRange,
                'hasSiteColumn' => $hasSiteColumn,
                'filterSite' => $filterSite,
            ];

            $results['warnings'] = $this->reliabilityWarnings($pdfData, $results, $this->excelParser->warnings());

            return view('compare', ['results' => $results]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['error' => 'Error processing files: ' . $e->getMessage()]);
        } finally {
            // The uploads hold patient data: never leave them behind, whatever happened.
            @unlink($fullExcelPath);
            @unlink($fullPdfPath);
        }
    }

    /**
     * Everything that means the comparison may be incomplete. The page must say so
     * rather than present a partial reading of the files as the truth.
     *
     * @return string[]
     */
    private function reliabilityWarnings(array $pdfData, array $results, array $excelWarnings): array
    {
        $warnings = [];
        $format = fn (float $amount) => number_format($amount, 2, ',', ' ');

        if ($pdfData['clinic'] === 'unknown') {
            $warnings[] = "Clinique non reconnue dans le PDF: aucun filtre de site n'a ete applique a votre fichier.";
        }

        if ($pdfData['dateRange']['start'] === null) {
            $warnings[] = 'Periode introuvable dans le PDF: toutes les dates de votre fichier ont ete comparees.';
        }

        if ($pdfData['treatments']->isEmpty()) {
            $warnings[] = "Aucune ligne de vente n'a pu etre lue dans le PDF.";
        }

        foreach ($pdfData['unparsedLines'] as $line) {
            $warnings[] = 'Ligne du PDF non comprise, donc non comptee: ' . $line;
        }

        $printedTotal = $pdfData['printedTotal'];
        $readTotal = (float) $results['summary']['pdfTotal'];

        if ($printedTotal === null) {
            $warnings[] = 'Total introuvable dans le PDF: impossible de verifier que toutes ses lignes ont ete lues.';
        } elseif (abs($printedTotal - $readTotal) > 0.01) {
            $warnings[] = sprintf(
                'Le total imprime sur le PDF (%s CHF) differe de la somme des lignes lues (%s CHF), ecart de %s CHF: des lignes du PDF ont ete mal lues ou ignorees.',
                $format($printedTotal),
                $format($readTotal),
                $format($printedTotal - $readTotal)
            );
        }

        foreach ($excelWarnings as $warning) {
            $warnings[] = 'Fichier Excel, ' . $warning;
        }

        return $warnings;
    }
}
