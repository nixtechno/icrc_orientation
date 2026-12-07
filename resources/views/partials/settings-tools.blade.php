{{-- Maintenance jobs administrators run here instead of on the server. Each card says what it will change before it runs. --}}
@php($t = $tools)
@if($t['venue'])<p class="notice">This is the venue copy. Attendance days, sign-ins and badges are changed on the live site and reach this venue on the next sync. Only database updates and clearing the cache run here.</p>@endif

<section class="card settings-tool" aria-labelledby="tool-cache">
<h2 id="tool-cache">Clear the cache</h2>
<p class="muted">Run this after uploading new code to the server. It clears cached settings, routes, pages and data so the site uses the latest version. Nothing people have entered is removed.</p>
<form method="post" action="/settings/tools/cache">@csrf<button>Clear the cache</button></form>
</section>

<section class="card settings-tool" aria-labelledby="tool-database">
<h2 id="tool-database">Database updates</h2>
@if($t['pending'])
<p>{{ count($t['pending']) }} {{ count($t['pending']) === 1 ? 'update is' : 'updates are' }} waiting. They add new features' storage and do not change existing records.</p>
<ul class="settings-tool-list">@foreach($t['pending'] as $name)<li><code>{{ $name }}</code></li>@endforeach</ul>
<form method="post" action="/settings/tools/database">@csrf<button>Apply database updates</button></form>
@else<p class="muted">The database is up to date.</p>@endif
</section>

@if($t['feedbackTime'])<section class="card settings-tool" aria-labelledby="tool-feedback">
<h2 id="tool-feedback">Daily training feedback</h2>
<p class="muted">On each programme day the feedback form pops up on the portal for staff at this time ({{ \App\Services\Access::programme()->timezoneLabel() }} time). It is compulsory: it stays open until they send it. Switch it off when the end-of-programme survey takes over, so staff are not asked for both. <a href="/training-feedback">See the feedback</a>.</p>
<p><strong>{{ $t['feedbackOn'] ? 'On. Opens at '.$t['feedbackTime'].' each programme day.' : 'Off. Staff are not asked for daily feedback.' }}</strong></p>
@unless($t['venue'])<form method="post" action="/settings/tools/feedback-time" class="settings-tool-inline">@csrf<label class="settings-tool-check"><input type="checkbox" name="enabled" value="1" @checked($t['feedbackOn'])> Daily feedback switched on</label><label>Opens at<input type="time" name="time" value="{{ $t['feedbackTime'] }}" required></label><button>Save</button></form>@endunless
</section>

@endif
@if($t['survey'])@php($opensAt=$t['survey']['opens_at'])<section class="card settings-tool" aria-labelledby="tool-survey">
<h2 id="tool-survey">End-of-programme survey</h2>
<p class="muted">The 30-question survey on the whole programme. It opens once, for every staff member, at the day and time you set ({{ \App\Services\Access::programme()->timezoneLabel() }} time), and stays open until you switch it off. It pops up on the portal and cannot be closed until it is sent. Answers are saved as they are given, so staff can finish later on any device. Each person sends it once. <a href="/programme-survey/results">See the responses</a>.</p>
<p><strong>{{ !$t['survey']['enabled'] ? 'Off. Staff cannot see the survey.' : ($t['survey']['open'] ? 'Open since '.$opensAt->format('l j F Y, H:i').'.' : 'Scheduled to open on '.$opensAt->format('l j F Y \a\t H:i').'.') }}</strong> {{ $t['survey']['responses'] }} {{ $t['survey']['responses'] === 1 ? 'response' : 'responses' }} so far.</p>
@unless($t['venue'])<form method="post" action="/settings/tools/survey" class="settings-tool-inline">@csrf<label class="settings-tool-check"><input type="checkbox" name="enabled" value="1" @checked($t['survey']['enabled'])> Survey switched on</label><label>Opens on<input type="date" name="date" value="{{ $opensAt?->format('Y-m-d') ?? now(\App\Services\Access::programme()->timezone)->toDateString() }}" required></label><label>At<input type="time" name="time" value="{{ $opensAt?->format('H:i') ?? '16:00' }}" required></label><button>Save survey schedule</button></form>@endunless
</section>
@endif<section class="card settings-tool" aria-labelledby="tool-days">
<h2 id="tool-days">Take attendance all day</h2>
<p class="muted">Every programme day records every scan, from 00:00 to 23:59, with no late time. Cancelled days are left alone.</p>
@if($t['notAllDay'])<p>{{ $t['notAllDay'] }} programme {{ $t['notAllDay'] === 1 ? 'day is' : 'days are' }} not set up this way yet.</p>
@unless($t['venue'])<form method="post" action="/settings/tools/attendance-days">@csrf<button>Take attendance all day on every programme day</button></form>@endunless
@else<p class="muted">Every programme day already takes attendance all day.</p>@endif
</section>

<section class="card settings-tool" aria-labelledby="tool-pdfs">
<h2 id="tool-pdfs">Record badges printed from Create badge</h2>
<p class="muted">Badges printed with Print badge on the badge editor, before it recorded prints, still show as not printed. Tick the badges that were printed and handed over. Each is marked printed and collected at the time it was made at the desk, or when its PDF was opened. Run this before using badge print times as sign-ins.</p>
@if($t['unrecorded']->isNotEmpty())
@if($t['venue'])<p>{{ $t['unrecorded']->count() }} {{ $t['unrecorded']->count() === 1 ? 'badge is' : 'badges are' }} not recorded as printed.</p>
@else<form method="post" action="/settings/tools/badges-printed">@csrf
<ul class="settings-tool-list">@foreach($t['unrecorded'] as $row)<li><label><input type="checkbox" name="badges[]" value="{{ $row['badge']->id }}"> {{ $row['badge']->snapshot['name'] ?? 'Badge '.$row['badge']->id }} <span class="muted">· {{ ucfirst($row['badge']->category) }} · printed {{ $row['at']->timezone('Africa/Lagos')->format('D j M, H:i') }}</span></label></li>@endforeach</ul>
<button>Record the ticked badges as printed</button></form>@endif
@else<p class="muted">Every badge is recorded as printed.</p>@endif
</section>

<section class="card settings-tool" aria-labelledby="tool-signins">
<h2 id="tool-signins">Use badge print times as sign-ins</h2>
<p class="muted">For a day when staff collected their badge on arrival: the badge print time becomes their sign-in. Staff with a printed badge but no scan get a record. Anyone who signed in earlier keeps their own time.</p>
@if($t['signinDay'])
<form method="get" action="/settings" class="settings-tool-row"><input type="hidden" name="tab" value="tools"><label>Programme day<select name="signin_date" onchange="this.form.submit()">@foreach($t['days'] as $day)<option value="{{ $day->date->toDateString() }}" @selected($day->is($t['signinDay']))>{{ $day->date->format('D j M') }}</option>@endforeach</select></label><noscript><button class="secondary small">Show</button></noscript></form>
@php($s = $t['signins'])
@if($s['updated'] + $s['created'])
<p>On {{ $t['signinDay']->date->format('l j F') }}: {{ $s['updated'] }} {{ $s['updated'] === 1 ? 'record gets' : 'records get' }} a sign-in from the badge print time and {{ $s['created'] }} {{ $s['created'] === 1 ? 'record is' : 'records are' }} added. {{ $s['unchanged'] }} already {{ $s['unchanged'] === 1 ? 'has' : 'have' }} an earlier sign-in.</p>
@unless($t['venue'])<form method="post" action="/settings/tools/signins">@csrf<input type="hidden" name="date" value="{{ $t['signinDay']->date->toDateString() }}"><button>Use badge print times as sign-ins for {{ $t['signinDay']->date->format('j M') }}</button></form>@endunless
@else<p class="muted">Nothing to change on {{ $t['signinDay']->date->format('l j F') }}: no staff badges printed that day are missing a sign-in.</p>@endif
@endif
</section>

@if($t['signinDay'])
<section class="card settings-tool" aria-labelledby="tool-signed-out">
<h2 id="tool-signed-out">Sign in staff who only signed out</h2>
<p class="muted">Staff who scanned out on {{ $t['signinDay']->date->format('l j F') }} but have no sign-in, for example because their badge was printed before that day. Tick the people who were there and enter when they arrived. A sign-in is never later than the person's sign-out. Change the day in the card above.</p>
@if($t['signedOutOnly']->isNotEmpty())
@if($t['venue'])<p>{{ $t['signedOutOnly']->count() }} {{ $t['signedOutOnly']->count() === 1 ? 'person' : 'people' }} signed out without signing in.</p>
@else<form method="post" action="/settings/tools/signed-out-only">@csrf<input type="hidden" name="date" value="{{ $t['signinDay']->date->toDateString() }}">
<ul class="settings-tool-list">@foreach($t['signedOutOnly'] as $record)<li><label><input type="checkbox" name="records[]" value="{{ $record->id }}"> {{ $record->staff_name }} <span class="muted">· signed out {{ $record->checked_out_at->timezone('Africa/Lagos')->format('H:i') }}</span></label></li>@endforeach</ul>
<div class="settings-tool-row"><label>Sign-in time<input type="time" name="time" value="08:00" required></label><button>Sign in the ticked staff</button></div></form>@endif
@else<p class="muted">Nobody signed out without signing in on {{ $t['signinDay']->date->format('l j F') }}.</p>@endif
</section>
@endif

<section class="card settings-tool" aria-labelledby="tool-badges">
<h2 id="tool-badges">Mark printed badges as collected</h2>
<p class="muted">For badges handed out as they were printed. Each printed badge is marked collected at its print time. Badges printed at the self-service print station are marked collected automatically.</p>
@if($t['uncollected'])<p>{{ $t['uncollected'] }} printed {{ $t['uncollected'] === 1 ? 'badge is' : 'badges are' }} not marked collected.</p>
@unless($t['venue'])<form method="post" action="/settings/tools/badges-collected">@csrf<button>Mark {{ $t['uncollected'] }} printed {{ $t['uncollected'] === 1 ? 'badge' : 'badges' }} as collected</button></form>@endunless
@else<p class="muted">Every printed badge is marked collected.</p>@endif
</section>
