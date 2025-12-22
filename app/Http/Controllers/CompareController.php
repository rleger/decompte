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

            $results['meta'] = [
                'clinic' => $clinic,
                'dateRange' => $dateRange,
                'hasSiteColumn' => $hasSiteColumn,
                'filterSite' => $filterSite,
            ];

            @unlink($fullExcelPath);
            @unlink($fullPdfPath);

            return view('compare', ['results' => $results]);
        } catch (\Exception $e) {
            @unlink($fullExcelPath);
            @unlink($fullPdfPath);

            return back()->withErrors(['error' => 'Error processing files: ' . $e->getMessage()]);
        }
    }
}
