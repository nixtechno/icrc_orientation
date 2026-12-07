{{-- The end-of-programme survey: pops up on the portal at the time set in Data tools and cannot be closed until it is sent.
     One question at a time. Each answer is saved as it is given (programme-survey.js), so a person can carry on later,
     on this or any other device, from where they stopped. --}}
@php($questions=\App\Models\ProgrammeSurvey::questions())@php($draft=\App\Models\ProgrammeSurvey::draftFor(auth()->user()))
<link rel="stylesheet" href="{{ asset('training-feedback.css') }}?v=20261103h"><link rel="stylesheet" href="{{ asset('programme-survey.css') }}?v=20261207c"><script src="{{ asset('programme-survey.js') }}?v=20261207c" defer></script>
<dialog class="feedback-dialog survey-dialog" data-survey-dialog data-opens-at="{{ $opens->toIso8601String() }}" data-server-now="{{ now()->toIso8601String() }}" data-progress-url="/programme-survey/progress" aria-labelledby="survey-title">
<form method="post" action="/programme-survey" novalidate>@csrf
<header class="feedback-head"><span class="feedback-eyebrow">End-of-programme survey</span><p class="feedback-activity" data-survey-section>ICRC SCODEX 2026</p>
<div class="feedback-progress" data-survey-progress hidden><span class="feedback-count" data-survey-count aria-live="polite"></span><div class="survey-bar" aria-hidden="true"><i data-survey-bar></i></div></div></header>
<div class="feedback-body">
<section class="feedback-step feedback-thanks" data-survey-step><span class="feedback-tick" aria-hidden="true">&#9733;</span><h2 id="survey-title">How was SCODEX 2026?</h2><p class="feedback-important">Your feedback is very important to us.</p><p class="feedback-intro">Thirty questions on the whole programme. Your answers are saved as you go, so you can finish later on this or any other device.</p><p class="feedback-meta">Estimated completion time: 8 minutes</p><p class="survey-resume" data-survey-resume hidden></p></section>
@foreach($questions as $key=>$q)@php($value=old($key,$draft[$key]??null))
<fieldset class="feedback-step" data-survey-step data-key="{{ $key }}" data-type="{{ $q['type'] }}" data-section="{{ $q['section'] }}" @if($q['required']) data-required @endif hidden><legend class="survey-q">{{ $q['text'] }}</legend>
@if($q['type']==='rating')<div class="rating-stars">@foreach(\App\Models\ProgrammeSurvey::SCALE as $n=>$word)<input class="rating-input" type="radio" id="survey-{{ $key }}-{{ $n }}" name="{{ $key }}" value="{{ $n }}" @checked((int)$value===$n)><label for="survey-{{ $key }}-{{ $n }}" title="{{ $word }}"><span class="rating-star" aria-hidden="true">&#9733;</span><span class="rating-caption">{{ $word }}</span><span class="sr-only">{{ $n }} – {{ $word }}</span></label>@endforeach</div><output class="rating-word" data-rating-word></output>
@elseif($q['type']==='choice')<div class="survey-pick">@foreach($q['options'] as $i=>$option)<input type="radio" id="survey-{{ $key }}-{{ $i }}" name="{{ $key }}" value="{{ $option }}" @checked($value===$option)><label for="survey-{{ $key }}-{{ $i }}">{{ $option }}</label>@endforeach</div>
@else<p class="feedback-question">{{ $q['required'] ? 'Write a few words.' : 'This is optional.' }}</p><label class="feedback-comment"><span class="sr-only">Your answer</span><textarea name="{{ $key }}" maxlength="3000" rows="5" placeholder="Your answer" data-survey-text>{{ $value }}</textarea><small class="feedback-chars" data-survey-chars></small></label>@endif
<p class="feedback-error" data-survey-error @error($key) data-server-error @else hidden @enderror>@error($key){{ $message }}@else{{ $q['type']==='text' ? 'Write an answer to continue.' : 'Choose an answer to continue.' }}@enderror</p>
</fieldset>@endforeach
</div>
<div class="feedback-actions"><button type="button" class="secondary" data-survey-back hidden>Back</button><small class="survey-saved" data-survey-saved aria-live="polite"></small><span class="feedback-spacer"></span><button type="button" data-survey-next>Start</button><button data-survey-submit hidden>Send my answers</button></div>
</form></dialog>
