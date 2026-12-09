@extends('layout')
@section('title','End-of-programme survey · ICRC SCODEX 2026')
@section('content')<link rel="stylesheet" href="{{ asset('activity-manage.css') }}?v=20261102b"><link rel="stylesheet" href="{{ asset('programme-survey.css') }}?v=20261207c">
@php($opensAt=$schedule['opens_at'])
<div class="page-heading"><div><div class="eyebrow">PROGRAMME INSIGHT</div><h1>End-of-programme survey</h1>
<p class="muted">{{ !$schedule['enabled'] ? 'The survey is switched off.' : ($open ? 'Open since '.$opensAt->format('l j F Y, H:i').'.' : 'Scheduled to open on '.$opensAt->format('l j F Y \a\t H:i').'.') }} Change this in Settings &rarr; Data tools.</p></div><div class="buttons"><a class="button secondary" href="/programme-survey/export">Download results (Excel)</a></div></div>
<nav class="view-tabs" aria-label="Report views"><a href="/reports"><strong>Programme report</strong></a><a href="/reports?tab=exports"><strong>Exports</strong></a><a href="/reports?tab=usage"><strong>Portal usage</strong></a>@if(\App\Models\TrainingFeedback::ready())<a href="/training-feedback"><strong>Training feedback</strong></a>@endif<a href="/programme-survey/results" aria-current="page"><strong>Programme survey</strong></a></nav>
<section class="card survey-summary"><div><span class="label">Responses</span><strong>{{ $responses }}</strong><small>of {{ $staffCount }} active staff</small></div><div><span class="label">Response rate</span><strong>{{ $staffCount ? round(100*$responses/$staffCount) : 0 }}%</strong><small>{{ $waiting->count() }} still to answer</small></div>@php($ratings=$questions->where('type','rating')->whereNotNull('average'))<div><span class="label">Average rating</span><strong>{{ $ratings->isNotEmpty() ? number_format($ratings->avg('average'),1) : '—' }}</strong><small>across all rating questions, out of 5</small></div></section>
@foreach($questions->groupBy('section',true) as $section=>$items)
<section class="card survey-section"><h2><span>{{ chr(64+$loop->iteration) }}</span>{{ $section }}</h2>
@foreach($items as $q)<div class="survey-result"><p class="survey-result-q"><b>{{ $q['number'] }}</b>{{ $q['text'] }}</p>
@if($q['type']==='rating')<div class="survey-result-row"><strong class="survey-average">{{ $q['average'] === null ? '—' : number_format($q['average'],1) }}<small>/ 5</small></strong><div class="survey-bars">@foreach($q['counts'] as $value=>$count)<span title="{{ \App\Models\ProgrammeSurvey::SCALE[$value] }}: {{ $count }}"><i style="height:{{ $q['answered'] ? max(3, round(46*$count/$q['answered'])) : 3 }}px"></i><small>{{ $value }}</small><b>{{ $count }}</b></span>@endforeach</div></div>
@elseif($q['type']==='choice')<ul class="survey-choices">@foreach($q['counts'] as $option=>$count)<li><span>{{ $option }}</span><i style="width:{{ $q['answered'] ? round(100*$count/$q['answered']) : 0 }}%"></i><b>{{ $count }}</b></li>@endforeach</ul>
@else @if($q['answers'])<ul class="survey-answers">@foreach($q['answers'] as $answer)<li class="preline">{{ $answer }}</li>@endforeach</ul>@else<p class="muted">No answers yet.</p>@endif @endif
</div>@endforeach
</section>@endforeach
<section class="card"><h2>Still to answer ({{ $waiting->count() }})</h2>@if($waiting->isEmpty())<p class="muted">Everyone has answered.</p>@else<ul class="survey-people">@foreach($waiting as $person)<li>{{ $person->name }}@if(in_array($person->id,$started))<small>started</small>@endif</li>@endforeach</ul>@endif</section>
@endsection
