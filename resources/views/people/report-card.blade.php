{{-- One person's printable report card, opened in its own tab from Staff management. --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Report card · {{ $user->name }}</title>
@include('people.report-card-styles')
</head>
<body>
<div class="toolbar"><span>Report card for {{ $user->name }}. Check the figures, then print or save as PDF.</span><button type="button" onclick="window.print()">Print</button></div>
@include('people.report-card-sheet')
</body>
</html>
