<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Comparaison des decomptes
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if ($errors->any())
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @isset($results)
            {{-- Compact form when results are shown --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4 mb-6">
                <form action="{{ route('compare.submit') }}" method="POST" enctype="multipart/form-data" id="compareForm">
                    @csrf
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="flex-1 min-w-[200px]">
                            <label class="flex items-center gap-2 cursor-pointer border-2 border-dashed border-gray-300 rounded-lg px-4 py-2 hover:border-indigo-500 transition-colors" id="excel_dropzone">
                                <input type="file" name="excel_file" id="excel_file" accept=".xlsx,.xls" required class="hidden" onchange="updateFileName('excel_file', 'excel_label', 'excel_dropzone', 'excel_icon')">
                                <svg id="excel_icon" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span id="excel_label" class="text-gray-600 text-sm truncate">Votre decompte</span>
                            </label>
                        </div>
                        <div class="flex-1 min-w-[200px]">
                            <label class="flex items-center gap-2 cursor-pointer border-2 border-dashed border-gray-300 rounded-lg px-4 py-2 hover:border-indigo-500 transition-colors" id="pdf_dropzone">
                                <input type="file" name="pdf_file" id="pdf_file" accept=".pdf" required class="hidden" onchange="updateFileName('pdf_file', 'pdf_label', 'pdf_dropzone', 'pdf_icon')">
                                <svg id="pdf_icon" class="w-5 h-5 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span id="pdf_label" class="text-gray-600 text-sm truncate">Decompte clinique</span>
                            </label>
                        </div>
                        <button type="submit" id="submitBtn" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 focus:bg-indigo-700 active:bg-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150 disabled:opacity-50 disabled:cursor-not-allowed">
                            <span id="btnText">Comparer</span>
                            <span id="btnLoading" class="hidden">
                                <svg class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                            </span>
                        </button>
                    </div>
                </form>
            </div>
            @else
            {{-- Full form when no results --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 mb-6">
                <form action="{{ route('compare.submit') }}" method="POST" enctype="multipart/form-data" id="compareForm">
                    @csrf
                    <div class="text-center mb-8">
                        <h3 class="text-lg font-medium text-gray-900 mb-2">Comparez vos decomptes</h3>
                        <p class="text-sm text-gray-500">Selectionnez votre fichier Excel et le decompte PDF de la clinique pour identifier les differences.</p>
                    </div>
                    <div class="grid md:grid-cols-2 gap-6 mb-6">
                        <div>
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Votre decompte</h4>
                            <div class="border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-indigo-500 transition-all cursor-pointer" id="excel_dropzone">
                                <input type="file" name="excel_file" id="excel_file" accept=".xlsx,.xls" required
                                       class="hidden" onchange="updateFileName('excel_file', 'excel_label', 'excel_dropzone', 'excel_icon')">
                                <label for="excel_file" class="cursor-pointer block">
                                    <svg id="excel_icon" class="mx-auto h-12 w-12 text-gray-400 mb-4 transition-colors" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                                    </svg>
                                    <span id="excel_label" class="text-gray-600 transition-colors block">Cliquez pour selectionner</span>
                                    <span class="text-xs text-gray-400 mt-1 block">Fichier Excel (.xlsx)</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <h4 class="text-sm font-medium text-gray-700 mb-3">Decompte de la clinique</h4>
                            <div class="border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-indigo-500 transition-all cursor-pointer" id="pdf_dropzone">
                                <input type="file" name="pdf_file" id="pdf_file" accept=".pdf" required
                                       class="hidden" onchange="updateFileName('pdf_file', 'pdf_label', 'pdf_dropzone', 'pdf_icon')">
                                <label for="pdf_file" class="cursor-pointer block">
                                    <svg id="pdf_icon" class="mx-auto h-12 w-12 text-gray-400 mb-4 transition-colors" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                                    </svg>
                                    <span id="pdf_label" class="text-gray-600 transition-colors block">Cliquez pour selectionner</span>
                                    <span class="text-xs text-gray-400 mt-1 block">Fichier PDF</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="text-center">
                        <button type="submit" id="submitBtn" class="inline-flex items-center px-6 py-3 bg-indigo-600 border border-transparent rounded-md font-semibold text-sm text-white uppercase tracking-widest hover:bg-indigo-700 focus:bg-indigo-700 active:bg-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150 disabled:opacity-50 disabled:cursor-not-allowed">
                            <span id="btnText">Comparer les fichiers</span>
                            <span id="btnLoading" class="hidden inline-flex items-center">
                                <svg class="animate-spin w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                Traitement en cours...
                            </span>
                        </button>
                    </div>
                </form>
            </div>
            @endisset

            @isset($results)
                @if(count($results['warnings'] ?? []) > 0)
                    <div class="bg-red-50 border border-red-300 rounded-lg p-4 mb-6">
                        <h4 class="text-sm font-semibold text-red-800">Attention: cette comparaison est peut-etre incomplete ({{ count($results['warnings']) }})</h4>
                        <ul class="mt-2 text-sm text-red-700 space-y-1 list-disc list-inside">
                            @foreach($results['warnings'] as $warning)
                                <li class="break-words">{{ $warning }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Info card --}}
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 mb-6">
                    <div class="grid md:grid-cols-3 gap-4 text-sm">
                        <div>
                            <span class="text-gray-500">Clinique:</span>
                            <span class="font-medium text-gray-900 ml-2">{{ ucfirst($results['meta']['clinic']) }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500">Periode:</span>
                            <span class="font-medium text-gray-900 ml-2">
                                {{ $results['meta']['dateRange']['start'] ?? 'N/A' }} au {{ $results['meta']['dateRange']['end'] ?? 'N/A' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-gray-500">Filtre:</span>
                            <span class="font-medium text-gray-900 ml-2">{{ $results['meta']['filterSite'] ?? 'Aucun' }}</span>
                        </div>
                    </div>
                </div>

                {{-- Summary cards --}}
                <div class="grid md:grid-cols-4 gap-4 mb-6">
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-5 text-center">
                        <div class="text-3xl font-bold text-green-600">{{ $results['summary']['matchCount'] }}</div>
                        <div class="text-gray-500 text-sm mt-1">Correspondances</div>
                    </div>
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-5 text-center">
                        <div class="text-3xl font-bold text-amber-500">{{ $results['summary']['mismatchCount'] }}</div>
                        <div class="text-gray-500 text-sm mt-1">Differences</div>
                    </div>
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-5 text-center">
                        <div class="text-3xl font-bold text-red-600">{{ $results['summary']['missingFromClinicCount'] }}</div>
                        <div class="text-gray-500 text-sm mt-1">Absents clinique</div>
                    </div>
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-5 text-center">
                        <div class="text-3xl font-bold text-purple-600">{{ $results['summary']['missingFromExcelCount'] }}</div>
                        <div class="text-gray-500 text-sm mt-1">Absents Excel</div>
                    </div>
                </div>

                {{-- Totals --}}
                <div class="grid md:grid-cols-2 gap-4 mb-6">
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-5">
                        <div class="text-gray-500 text-sm">Votre decompte</div>
                        <div class="text-2xl font-bold text-gray-900">{{ number_format($results['summary']['excelTotal'], 2, ',', ' ') }} CHF</div>
                    </div>
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-5">
                        <div class="text-gray-500 text-sm">Decompte {{ ucfirst($results['meta']['clinic']) }}</div>
                        <div class="text-2xl font-bold text-gray-900">{{ number_format($results['summary']['pdfTotal'], 2, ',', ' ') }} CHF</div>
                        @if(($results['summary']['pdfPrintedTotal'] ?? null) !== null)
                            @if(abs($results['summary']['pdfPrintedTotal'] - $results['summary']['pdfTotal']) <= 0.01)
                                <div class="text-xs text-green-600 mt-1">Identique au total imprime sur le PDF</div>
                            @else
                                <div class="text-xs text-red-600 mt-1">Total imprime sur le PDF: {{ number_format($results['summary']['pdfPrintedTotal'], 2, ',', ' ') }} CHF</div>
                            @endif
                        @endif
                    </div>
                </div>

                @if(count($results['amountMismatches']) > 0)
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 mb-6">
                        <h3 class="text-lg font-semibold text-amber-600 mb-4 flex items-center">
                            <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                            </svg>
                            Differences de montant ({{ count($results['amountMismatches']) }})
                        </h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-amber-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Patient</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Votre decompte</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Clinique</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Difference</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($results['amountMismatches'] as $item)
                                        <tr class="hover:bg-amber-50">
                                            <td class="px-4 py-3 text-sm text-gray-900">{{ $item['date'] }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                {{ $item['patient'] }}
                                                @if(isset($item['fuzzyMatch']) && $item['fuzzyMatch'])
                                                    <span class="text-xs text-orange-500 ml-1">(fuzzy)</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900 text-right">{{ number_format($item['excelAmount'], 2, ',', ' ') }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900 text-right">{{ number_format($item['pdfAmount'], 2, ',', ' ') }}</td>
                                            <td class="px-4 py-3 text-sm font-medium text-right {{ $item['difference'] > 0 ? 'text-green-600' : 'text-red-600' }}">
                                                {{ $item['difference'] > 0 ? '+' : '' }}{{ number_format($item['difference'], 2, ',', ' ') }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if(count($results['likelyMatches'] ?? []) > 0)
                    <div class="bg-orange-50 border border-orange-200 rounded-lg p-6 mb-6">
                        <h3 class="text-lg font-semibold text-orange-700 mb-2">Correspondances probables ({{ count($results['likelyMatches']) }})</h3>
                        <p class="text-sm text-orange-700 mb-4">Ces entrees sans correspondance exacte sont probablement la meme visite, enregistree differemment de chaque cote. A verifier: elles restent listees comme absentes ci-dessous.</p>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-orange-200">
                                <thead>
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Votre fichier</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Clinique</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pourquoi</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Votre decompte</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Clinique</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Difference</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-orange-200">
                                    @foreach($results['likelyMatches'] as $likely)
                                        <tr>
                                            <td class="px-4 py-3 text-sm text-gray-900">{{ $likely['excelDate'] }}<br><span class="font-medium">{{ $likely['excelPatient'] }}</span></td>
                                            <td class="px-4 py-3 text-sm text-gray-900">{{ $likely['pdfDate'] }}<br><span class="font-medium">{{ $likely['pdfPatient'] }}</span></td>
                                            <td class="px-4 py-3 text-sm text-orange-700">
                                                @switch($likely['reason'])
                                                    @case('name') Meme date, meme nom de famille @break
                                                    @case('date') Meme patient, autre date @break
                                                    @default Meme date, meme montant
                                                @endswitch
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900 text-right">{{ number_format($likely['excelAmount'], 2, ',', ' ') }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900 text-right">{{ number_format($likely['pdfAmount'], 2, ',', ' ') }}</td>
                                            <td class="px-4 py-3 text-sm font-medium text-right {{ abs($likely['difference']) <= 0.01 ? 'text-gray-500' : ($likely['difference'] > 0 ? 'text-green-600' : 'text-red-600') }}">
                                                {{ $likely['difference'] > 0.01 ? '+' : '' }}{{ number_format($likely['difference'], 2, ',', ' ') }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if(count($results['missingFromClinic']) > 0)
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 mb-6">
                        <h3 class="text-lg font-semibold text-red-600 mb-2 flex items-center">
                            <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                            </svg>
                            Absents du decompte clinique ({{ count($results['missingFromClinic']) }})
                        </h3>
                        <p class="text-sm text-gray-500 mb-4">Entrees presentes dans votre fichier mais absentes du decompte de la clinique.</p>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-red-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Patient</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Montant</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($results['missingFromClinic'] as $item)
                                        <tr class="hover:bg-red-50 {{ isset($item['potentialMatch']) ? 'bg-orange-50' : '' }}">
                                            <td class="px-4 py-3 text-sm text-gray-900">{{ $item['date'] }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                {{ $item['patient'] }}
                                                @if(isset($item['potentialMatch']))
                                                    <span class="text-xs text-orange-600 ml-1" title="Correspondance probable: {{ $item['potentialMatch'] }}">
                                                        ({{ $item['potentialMatch'] }}?)
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900 text-right">{{ number_format($item['amount'], 2, ',', ' ') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if(count($results['missingFromExcel']) > 0)
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 mb-6">
                        <h3 class="text-lg font-semibold text-purple-600 mb-2 flex items-center">
                            <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                            </svg>
                            Absents de votre fichier ({{ count($results['missingFromExcel']) }})
                        </h3>
                        <p class="text-sm text-gray-500 mb-4">Entrees presentes dans le decompte clinique mais absentes de votre fichier.</p>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-purple-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Patient</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Montant</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($results['missingFromExcel'] as $item)
                                        <tr class="hover:bg-purple-50 {{ isset($item['potentialMatch']) ? 'bg-orange-50' : '' }}">
                                            <td class="px-4 py-3 text-sm text-gray-900">{{ $item['date'] }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                {{ $item['patient'] }}
                                                @if(isset($item['potentialMatch']))
                                                    <span class="text-xs text-orange-600 ml-1" title="Correspondance probable: {{ $item['potentialMatch'] }}">
                                                        ({{ $item['potentialMatch'] }}?)
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900 text-right">{{ number_format($item['amount'], 2, ',', ' ') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if(count($results['matches']) > 0)
                    <details class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 mb-6">
                        <summary class="text-lg font-semibold text-green-600 cursor-pointer flex items-center">
                            <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                            </svg>
                            Correspondances ({{ count($results['matches']) }})
                        </summary>
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-green-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Patient</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Montant</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($results['matches'] as $item)
                                        <tr class="hover:bg-green-50">
                                            <td class="px-4 py-3 text-sm text-gray-900">{{ $item['date'] }}</td>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                {{ $item['patient'] }}
                                                @if(isset($item['fuzzyMatch']) && $item['fuzzyMatch'])
                                                    <span class="text-xs text-orange-500 ml-1">(fuzzy)</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-900 text-right">{{ number_format($item['excelAmount'], 2, ',', ' ') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            @endisset
        </div>
    </div>

    <script>
        function updateFileName(inputId, labelId, dropzoneId, iconId) {
            const input = document.getElementById(inputId);
            const label = document.getElementById(labelId);
            const dropzone = document.getElementById(dropzoneId);
            const icon = document.getElementById(iconId);

            if (input.files.length > 0) {
                label.textContent = input.files[0].name;
                label.classList.remove('text-gray-600');
                label.classList.add('text-green-600', 'font-medium');

                dropzone.classList.remove('border-gray-300', 'border-indigo-500', 'border-blue-500', 'bg-blue-50');
                dropzone.classList.add('border-green-500', 'bg-green-50');

                icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />';
                icon.classList.remove('text-gray-400');
                icon.classList.add('text-green-500');
            }
        }

        // Drag & drop support
        function setupDragDrop(dropzoneId, inputId, labelId, iconId, acceptedTypes) {
            const dropzone = document.getElementById(dropzoneId);
            const input = document.getElementById(inputId);

            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                dropzone.addEventListener(eventName, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                });
            });

            ['dragenter', 'dragover'].forEach(eventName => {
                dropzone.addEventListener(eventName, () => {
                    dropzone.classList.add('border-blue-500', 'bg-blue-50');
                    dropzone.classList.remove('border-gray-300', 'border-green-500', 'bg-green-50');
                });
            });

            ['dragleave', 'drop'].forEach(eventName => {
                dropzone.addEventListener(eventName, () => {
                    dropzone.classList.remove('border-blue-500', 'bg-blue-50');
                });
            });

            dropzone.addEventListener('drop', (e) => {
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    const file = files[0];
                    const fileExt = file.name.split('.').pop().toLowerCase();

                    if (acceptedTypes.includes(fileExt) || acceptedTypes.includes(file.type)) {
                        // Create a new DataTransfer to set files on input
                        const dataTransfer = new DataTransfer();
                        dataTransfer.items.add(file);
                        input.files = dataTransfer.files;
                        updateFileName(inputId, labelId, dropzoneId, iconId);
                    } else {
                        alert('Type de fichier non accepte. Veuillez utiliser un fichier ' + acceptedTypes.join(' ou '));
                    }
                }
            });
        }

        // Initialize drag & drop for both dropzones
        document.addEventListener('DOMContentLoaded', function() {
            setupDragDrop('excel_dropzone', 'excel_file', 'excel_label', 'excel_icon', ['xlsx', 'xls']);
            setupDragDrop('pdf_dropzone', 'pdf_file', 'pdf_label', 'pdf_icon', ['pdf']);
        });

        document.getElementById('compareForm').addEventListener('submit', function() {
            const btn = document.getElementById('submitBtn');
            const btnText = document.getElementById('btnText');
            const btnLoading = document.getElementById('btnLoading');

            btn.disabled = true;
            btnText.classList.add('hidden');
            btnLoading.classList.remove('hidden');
        });
    </script>
</x-app-layout>
