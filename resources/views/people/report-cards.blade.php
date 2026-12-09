{{-- Every participant's report sheet on one page, one per printed page, for the programme report's appendix. --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Report sheets · ICRC SCODEX 2026</title>
@include('people.report-card-styles')
<style>
.sheet+.sheet{margin-top:28px}
.toolbar a{color:var(--green);font-weight:700}
@media print{.sheet+.sheet{margin-top:0;break-before:page}}
</style>
</head>
<body>
<div class="toolbar"><span>{{ $cards->count() }} {{ $cards->count() === 1 ? 'report sheet' : 'report sheets' }}{{ $group ? ' for group '.$group : '' }}, one per page, in name order. Choose "Save as PDF" in the print window for a single file.</span><button type="button" onclick="window.print()">Print all</button></div>
@forelse($cards as $card)
@include('people.report-card-sheet', $card)
@empty
<article class="sheet"><p class="empty" style="padding:32px">No active staff{{ $group ? ' in group '.$group : '' }}.</p></article>
@endforelse
</body>
</html>
