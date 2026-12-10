{{-- One participant's report sheet: recorded figures only, no grades and no signatures. --}}
@php
    $percent = fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format($value, 1), '0'), '.').'%';
    $num = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    $words = ['present' => 'Present', 'late' => 'Late', 'excused' => 'Excused', 'absent' => 'Absent', 'upcoming' => 'Upcoming', 'none' => 'No attendance taken'];
    $short = ['present' => 'P', 'late' => 'L', 'excused' => 'E', 'absent' => 'A', 'upcoming' => '', 'none' => '–'];
    $band = fn ($score, $total) => ! $total ? 's-' : (($p = 100 * $score / $total) >= 85 ? 's5' : ($p >= 70 ? 's4' : ($p >= 50 ? 's3' : 's2')));
    $taken = $quizzes->whereIn('status', ['marked', 'awaiting'])->count();
@endphp
<article class="sheet">
  <header class="band">
    <img src="{{ $programme->logoUrl() }}" alt="ICRC logo">
    <div>
      <h1>Participant Report Card</h1>
      <p>ICRC SCODEX 2026 &middot; {{ $programme->starts_on->format('j M') }} – {{ $programme->ends_on->format('j M Y') }}</p>
    </div>
  </header>

  <section class="who">
    <div class="photo">@if($user->photo_path)<img src="/people/{{ $user->getRouteKey() }}/photo" alt="">@else Passport<br>photo @endif</div>
    <div>
      <p class="name">{{ $user->name }}</p>
      <div class="facts">@if($user->staff_number)<span>Staff no. <b>{{ $user->staff_number }}</b></span>@endif @if($user->gender)<span>Gender <b>{{ ucfirst($user->gender) }}</b></span>@endif</div>
    </div>
  </section>

  <section class="result">
    <div>
      <div class="label">Assessment average</div>
      <div class="mid">{{ $percent($assessmentAverage) }}</div>
      <div class="sub">{{ $taken }} of {{ $quizzes->count() }} assessments taken</div>
      <div class="meter"><i style="width:{{ $assessmentAverage ?? 0 }}%"></i></div>
    </div>
    <div>
      <div class="label">Attendance</div>
      <div class="mid">{{ $percent($attendance['percentage']) }}</div>
      <div class="sub">Attended {{ $attendance['numerator'] }} of {{ $attendance['denominator'] }} days so far</div>
      <div class="meter"><i style="width:{{ $attendance['percentage'] ?? 0 }}%"></i></div>
    </div>
  </section>

  <div class="body">
    <div class="two">
      <section>
        <h2>Daily Assessment <span>Score by day</span></h2>
        <div class="weeks">@foreach($grid as $week => $cells)<div class="week" style="grid-template-columns:52px repeat({{ max(5, $cells->count()) }},1fr)"><b>Week {{ $week }}</b>@foreach($cells as $cell)
          @if($cell['quiz'] === 'marked')<div class="cell {{ $band($cell['score'], $cell['total']) }}" title="{{ $cell['day']->date->format('D j M') }}"><small>D{{ $cell['day']->number }}</small><strong>{{ $num($cell['score']) }}/{{ $num($cell['total']) }}</strong></div>
          @else<div class="cell s-" title="{{ $cell['day']->date->format('D j M') }}: {{ ['none' => 'No assessment', 'open' => 'Not yet due', 'awaiting' => 'Awaiting marking', 'missed' => 'Not taken'][$cell['quiz']] }}"><small>D{{ $cell['day']->number }}</small><strong>{{ ['none' => '', 'open' => '', 'awaiting' => '…', 'missed' => '✕'][$cell['quiz']] }}</strong></div>@endif
        @endforeach</div>@endforeach</div>
        <div class="legend"><span><i class="s5"></i>85% and above</span><span><i class="s4"></i>70–84%</span><span><i class="s3"></i>50–69%</span><span><i class="s2"></i>Below 50%</span><span>✕ Not taken</span><span>… Awaiting marking</span></div>
      </section>
      <section>
        <h2>Attendance <span>{{ $tally['present'] + $tally['late'] }} days attended</span></h2>
        <div class="weeks">@foreach($grid as $week => $cells)<div class="week" style="grid-template-columns:52px repeat({{ max(5, $cells->count()) }},1fr)"><b>Week {{ $week }}</b>@foreach($cells as $cell)<div class="cell {{ $cell['attendance'] }}" title="{{ $cell['day']->date->format('D j M') }}: {{ $words[$cell['attendance']] }}"><small>D{{ $cell['day']->number }}</small><strong>{{ $short[$cell['attendance']] }}</strong></div>@endforeach</div>@endforeach</div>
        <div class="legend"><span><i class="present"></i>Present</span><span><i class="late"></i>Late</span><span><i class="excused"></i>Excused</span><span><i class="absent"></i>Absent</span><span><i class="upcoming"></i>Upcoming</span></div>
        <div class="tally"><span>Present <b>{{ $tally['present'] }}</b></span><span>Late <b>{{ $tally['late'] }}</b></span><span>Excused <b>{{ $tally['excused'] }}</b></span><span>Absent <b>{{ $tally['absent'] }}</b></span></div>
      </section>
    </div>

    <section>
      <h2>Assessments <span>Cohort average shown for comparison</span></h2>
      @if($quizzes->isEmpty())<p class="empty">No assessments have been assigned yet.</p>@else
      <div class="tw"><table><thead><tr><th>Day</th><th>Assessment</th><th class="n">Score</th><th class="n">Cohort avg</th></tr></thead><tbody>
      @foreach($quizzes as $q)<tr><td>{{ $q['day'] ? 'Day '.$q['day']->number : '—' }}<small>{{ $q['day']?->date->format('j M') }}</small></td><td>{{ $q['title'] }}@if($q['paper']) <small>Written on paper</small>@endif</td>
        <td class="n">@if($q['status'] === 'marked'){{ $num($q['score']) }} / {{ $num($q['total']) }}@else<span style="color:var(--muted)">{{ $q['paper'] && $q['status'] === 'missed' ? 'No score recorded' : ['awaiting' => 'Awaiting marking', 'missed' => 'Not taken', 'open' => 'Not yet due'][$q['status']] }}</span>@endif</td>
        <td class="n">{{ $q['cohort'] === null ? '—' : $num($q['cohort']) }}</td></tr>@endforeach
      </tbody></table></div>@endif
    </section>

    <section>
      <h2>Comments</h2>
      <div class="lines" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
    </section>
  </div>

  <footer class="foot"><span>Compiled from this participant's attendance and assessment records in the SCODEX portal.</span><span>Generated {{ $generatedAt->format('j F Y, H:i') }}</span></footer>
</article>
