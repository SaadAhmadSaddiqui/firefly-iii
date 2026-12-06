@extends('layout.v3.session')
@section('content')
    <link rel="stylesheet" href="v1/lib/bank-import/import.css?v={{ $FF_BUILD_TIME }}">
    <details class="card mb-3">
        <summary class="card-header"><span class="bi bi-filetype-pdf"></span> Expected statement format and import rules</summary>
        <div class="card-body">
            <p>Download the credit card statement as a PDF from ADCB, choose the target card, and upload the statement. Your browser extracts the text locally. You can also paste the statement rows.</p>
            <pre class="schema-pre">03/12/2026  EXAMPLE COFFEE SHOP  DR  75.00
29/11/2026  EXAMPLE RETAILER     CR  20.00</pre>
            <p class="mb-0">Debits become withdrawals and credits become refunds. Card payments are skipped because the Emirates NBD import already records them as transfers. Re-imports are matched by date, description, and amount.</p>
        </div>
    </details>
    @include('bank-import.partials.workflow', ['editorLabel' => 'Statement text'])
@endsection
@section('scripts')
    @include('bank-import.partials.scripts', ['config' => [
        'previewUrl' => route('bank-import.adcb.preview'),
        'importUrl' => route('bank-import.adcb.import'),
        'sourceAccountParamName' => 'source_account_id',
        'pdfModule' => \Illuminate\Support\Facades\Vite::asset('js/pages/bank-import/pdf.js'),
    ]])
@endsection
