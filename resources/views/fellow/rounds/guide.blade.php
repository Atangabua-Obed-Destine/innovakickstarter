{{-- The guide to Kickstart Rounds, in parts, written for the fellow's track: a data question about a file, or a program that reads test cases. --}}
@extends('layouts.app')

@section('title', 'Kickstart Rounds: the guide')
@section('crumb', 'The guide')

@php
    $md = fn ($text) => \App\Support\LessonMarkdown::render($text);
    $parts = ['why' => 'Why', 'ready' => 'Get ready', 'day' => 'On the day', 'example' => 'An example', 'rank' => 'The ranking', 'fair' => 'Fair play'];
    $code = $isData ? 'notebook or script' : 'code';
    $day = [
        ['Open the round when it starts', 'The problems appear at the start time, from A (easiest) to D (hardest). In the Rookie division, begin with A.'],
        ['Read the whole task', 'What goes in, what must come out, the limits, and the part that explains the sample. Most wrong answers come from one sentence that was skipped.'],
        ['Write your ' . ($isData ? 'notebook' : 'code') . ' on the sample first', 'Compare what you get with the sample output, line by line. The page does it for you: paste it in. Do not download your own input yet.'],
        ['Download the small input', 'It is made for you, and the clock starts: about ' . ($isData ? '8' : '4') . ' minutes. Run your ' . $code . ' on it at once.'],
        ['Give back two things', 'The output, as a file or pasted, and the ' . $code . ' you ran. The small input is judged at once.'],
        ['Not right? Look for the bug first', 'Then download a new small input. Each wrong try adds 4 minutes, but only if you solve that problem in the end.'],
        ['Right? The large input opens', 'It is bigger and has the hard cases' . ($isData ? ': the messy data that the task lists' : ': big numbers, edge cases, inputs too big for a slow solution') . '. You get one, and it is judged when the round ends.'],
        ['Go on to the next problem', 'Do not stay stuck. An easy problem solved is worth more than a hard one half done. Come back later.'],
    ];
    $quiz = $isData
        ? [["Q1: 19,000.00\nQ2: 5\nQ3: Mama Ngozi", 'The comma: numbers go in without spaces and commas.'], ["Q1: 19000.00\nQ2: 5\nQ3: Mama Ngozi", 'Yes. One line for each question, plain numbers, names exactly as in the file.'], ["Q1: 19000.00\nQ2: 5\nQ3: mama ngozi", 'The name: capitals count. Write it exactly as in the file.']]
        : [["Reading the file...\nCase #1: 66700\nCase #2: 1750", 'The first line: the judge reads everything your code prints. Take out what you print for yourself.'], ["Case #1: 66700\nCase #2: 1750", 'Yes. One line for each case, numbered from 1, and nothing else.'], ["Case 1: 66700\nCase 2: 1750", 'The # is missing. The start of each line must be exactly as in the task.']];
    $slips = $isData ? [
        'The notebook ran on the sample file, not on the file you downloaded.',
        'The large file has the problems the task lists: rows twice, empty values, spaces and capitals in names. Clean all of them.',
        'One question used the clean table and another one the raw data. Every answer comes from the same clean table.',
        'A percentage was given where a share from 0 to 1 was asked, or the other way round.',
    ] : [
        'The code ran on the sample file, not on the input you downloaded.',
        'Text was added instead of numbers: in JavaScript <code>"900" + "3"</code> is <code>"9003"</code>.',
        'The solution was too slow for the large input: a loop in a loop over 100,000 lines takes too long.',
        'A whole number got too big for its type. In Java, C# and C++ take <code>long</code>.',
    ];
@endphp

@section('content')
<div class="page read-page" x-data="guide({ tabs: {{ Js::from(array_keys($parts)) }} })">
    <header class="ph"><div><h1>Kickstart Rounds: the guide</h1><p>What a round is good for, how to get ready, and what to do on the day, written for {{ $track->name }}.</p></div></header>
    <div class="tabs-in tabs-in--l" role="tablist" aria-label="Parts of the guide" style="margin-top:0">@foreach($parts as $k => $name)<button type="button" role="tab" :aria-selected="at === '{{ $k }}' ? 'true' : 'false'" @click="go('{{ $k }}')">{{ $name }}</button>@endforeach</div>

    <div class="guide-in" x-show="at === 'why'">
        <section class="box read-page__t"><h2>Why rounds matter</h2><div class="lesson-md">{{ $md("For twenty years Google ran **Code Jam**, and for ten years **Kick Start**: online rounds where people from all over the world solved problems against the clock. **Google used them to find brilliant people.** Many engineers got their first big interview this way, without knowing anyone inside. Google closed them in 2023, but the idea stayed: many companies still begin with a timed task before any interview.\n\nKickstart Rounds bring that chance to I-NNOVA fellows. " . ($isData ? 'In Data Science the problems are real business questions on messy data: the work a data analyst is hired to do.' : 'The problems test what employers test: read a task carefully, turn it into code, and get it right in time.') . "\n\nA good result shows an employer something that a CV cannot: **you solve a problem you have never seen, alone, in time, and you can explain how.**") }}</div></section>
        <section><h2 class="h2">How to become one of them</h2>
            <ol class="box walk walk--one">
                @foreach([
                    ['flask', 'Do the warm-up', 'One easy problem, always open, never ranked.' . ($warmup ? ' <a class="text-link" href="' . e(route('rounds.show', $warmup)) . '">Open it</a>' : ' It opens before the first round.')],
                    ['book', 'Practise on past rounds', 'Every round stays open after its end, with the solutions and where most people lost points.'],
                    ['flag', 'Register and take part', 'Rookie in the early chapters, Open for everyone.'],
                    ['award', 'Reach the first three of your division', 'You get a badge on your I-NNOVA profile.'],
                    ['mic', 'Explain your solution in a short call', 'How you thought, and why your code works. It is exactly what an interviewer asks.'],
                    ['check', 'Get verified', 'Employers see your verified places on your talent profile and your portfolio.'],
                ] as [$i, $t, $x])<li><i>@include('portal.i', ['i' => $i])</i><div><b>{{ $t }}</b><p>{!! $x !!}</p></div></li>@endforeach
            </ol></section>
    </div>

    <div class="guide-in" x-show="at === 'ready'" x-cloak>
        <section class="box read-page__t"><h2>The day before</h2><p class="muted">Tick what you have. The ticks stay on this device.</p>@include('fellow.rounds._ready', ['key' => 'iks-ready-' . ($next->id ?? 'guide')])</section>
        <section class="box read-page__t"><h2>Which tools?</h2><p>{{ $isData ? 'The ones you like: pandas in Jupyter or Google Colab (what most fellows take), SQL, R, or a spreadsheet for the easy problem. You give back your answers and the file you worked in.' : 'Any language. The server compares your output with the right one. It never runs your code.' }}</p></section>
    </div>

    <div class="guide-in" x-show="at === 'day'" x-cloak>
        <ol class="box walk walk--one">@foreach($day as [$t, $x])<li><i>{{ $loop->iteration }}</i><div><b>{{ $t }}</b><p>{{ $x }}</p></div></li>@endforeach</ol>
        <section class="box read-page__t"><h2>What the squares on the scoreboard mean</h2><ul class="legend ranks__c">
            <li><i class="is-ok">@include('portal.i', ['i' => 'check'])</i><span><b>Right.</b> The points are yours.</span></li>
            <li><i class="is-no">@include('portal.i', ['i' => 'x'])</i><span><b>Not right,</b> or the clock ran out. Get a new small input.</span></li>
            <li><i class="is-wait">@include('portal.i', ['i' => 'clock'])</i><span><b>Waiting.</b> A large input, judged when the round ends.</span></li>
        </ul></section>
    </div>

    <div class="guide-in" x-show="at === 'example'" x-cloak>
        @if($isData)
            <section class="box read-page__t"><h2>The task</h2><div class="lesson-md">{{ $md("The file `market.csv` has `sale_id, stall, item, amount`. **Q1:** the total amount, with 2 decimals. **Q2:** the number of sales. **Q3:** the stall with the highest total. Some rows were typed twice: count each sale once.") }}</div></section>
            <section class="box read-page__t"><h2>1. Write it on the sample</h2><div class="lesson-md">{{ $md("```python\nimport pandas as pd\ndf = pd.read_csv('market-sample.csv')   # later: the file you download\ndf = df.drop_duplicates()                # rows typed twice count once\n\nprint('Q1:', f\"{df['amount'].sum():.2f}\")\nprint('Q2:', len(df))\nprint('Q3:', df.groupby('stall')['amount'].sum().idxmax())\n```\n\nThe sample output is `Q1: 19000.00`, `Q2: 5`, `Q3: Mama Ngozi`. Yours is the same? Then go on.") }}</div></section>
            <section class="box read-page__t"><h2>2. Your own file</h2><div class="lesson-md">{{ $md("Download your input, put it into Google Colab, change the file name in `pd.read_csv`, and run the notebook. Paste the three lines, and give back the notebook (**File, Download, .ipynb**).\n\nNumbers may differ by 0.01. Text must be exactly the same.") }}</div></section>
        @else
            <section class="box read-page__t"><h2>The task</h2><div class="lesson-md">{{ $md("Each basket has N products with a price and a quantity. For each basket print `Case #x: total`.") }}</div>
                <div class="rdp__two"><div><p><b>Sample input</b></p><div class="lesson-md"><pre><code>2
2
rice-50kg 32000 2
sugar-1kg 900 3
1
soap-bar 350 5</code></pre></div></div><div><p><b>Sample output</b></p><div class="lesson-md"><pre><code>Case #1: 66700
Case #2: 1750</code></pre></div></div></div>
                <p class="muted">The first line says how many cases follow. Every input begins like this, and every answer line begins with <code>Case #x:</code>, counted from 1.</p></section>
            <section class="box read-page__t" x-data="{ lang: 'js' }"><div class="rdp__h"><h2>1. Write it on the sample</h2><div class="tabs-in" role="tablist"><button type="button" role="tab" :aria-selected="lang === 'js' ? 'true' : 'false'" @click="lang = 'js'">JavaScript</button><button type="button" role="tab" :aria-selected="lang === 'py' ? 'true' : 'false'" @click="lang = 'py'">Python</button></div></div>
                <div class="lesson-md" x-show="lang === 'js'">{{ $md("```js\n// node solution.js input.txt > output.txt\nconst fs = require('fs');\nconst lines = fs.readFileSync(process.argv[2], 'utf8').split('\\n');\nlet at = 0;\nconst next = () => lines[at++].trim();\n\nconst T = Number(next());\nfor (let t = 1; t <= T; t++) {\n  const n = Number(next());\n  let total = 0;\n  for (let i = 0; i < n; i++) {\n    const [name, price, qty] = next().split(' ');\n    total += Number(price) * Number(qty);\n  }\n  console.log(`Case #\${t}: \${total}`);\n}\n```") }}</div>
                <div class="lesson-md" x-show="lang === 'py'" x-cloak>{{ $md("```python\n# python solution.py input.txt > output.txt\nimport sys\nlines = open(sys.argv[1]).read().split('\\n')\nat = 0\ndef next_line():\n    global at\n    at += 1\n    return lines[at - 1].strip()\n\nT = int(next_line())\nfor t in range(1, T + 1):\n    n = int(next_line())\n    total = 0\n    for _ in range(n):\n        name, price, qty = next_line().split()\n        total += int(price) * int(qty)\n    print(f'Case #{t}: {total}')\n```") }}</div>
                <p class="muted">Keep this file. From problem to problem only the middle changes: reading one case and working out its answer.</p></section>
            <section class="box read-page__t"><h2>2. Your own input</h2><div class="lesson-md">{{ $md("Run it on the sample first: `node solution.js sample.txt`. The same as the sample output? Then download your input, run `node solution.js A-small-7f3c.txt > output.txt`, and give back `output.txt` and `solution.js`.") }}</div></section>
        @endif
        <section class="box read-page__t" x-data="{ pick: null }"><h2>Which of these does the judge take?</h2>
            <div class="picks">@foreach($quiz as $n => [$text, $why])<button type="button" class="opt" :class="pick !== null && ({{ $n }} === 1 ? 'is-right' : (pick === {{ $n }} ? 'is-wrong' : 'is-dim'))" @click="pick = {{ $n }}"><pre>{{ $text }}</pre></button>@endforeach</div>
            @foreach($quiz as $n => [$text, $why])<p class="tells {{ $n === 1 ? 'is-ok' : 'is-no' }}" x-show="pick === {{ $n }}" x-cloak role="status">@include('portal.i', ['i' => $n === 1 ? 'check' : 'info'])<span>{{ $why }}</span></p>@endforeach
            <h3>Where points are lost most</h3><ul class="dots-in">@foreach($slips as $x)<li>{!! $x !!}</li>@endforeach<li>The input was downloaded before the {{ $code }} was ready, and the clock ran out.</li></ul></section>
    </div>

    <div class="guide-in" x-show="at === 'rank'" x-cloak>
        <section class="box read-page__t"><h2>How you are ranked</h2><ul class="dots-in">
            <li><b>Points first.</b> Every input you solve gives its points. Harder problems give more.</li>
            <li><b>Then the time:</b> of your last right answer, plus 4 minutes for each wrong try on the problems you solved.</li>
            <li>Large inputs count only when they are right, and you see that at the end.</li></ul></section>
        <section class="box read-page__t" x-data="{ said: '' }"><h2>Who is ahead?</h2><p>Awa and Ben both have 37 points. Awa's last right answer came after 1:10:00, with one wrong try. Ben's came after 1:12:00, with none.</p>
            <div class="acts"><button type="button" class="b" :class="said === 'Awa' && 'b--main'" @click="said = 'Awa'">Awa</button><button type="button" class="b" :class="said === 'Ben' && 'b--main'" @click="said = 'Ben'">Ben</button></div>
            <p class="tells" :class="said === 'Ben' ? 'is-ok' : 'is-no'" x-show="said" x-cloak role="status">@include('portal.i', ['i' => 'info'])<span><b x-text="said === 'Ben' ? 'Yes, Ben.' : 'Look at the wrong try.'"></b> It adds 4 minutes, so Awa has 1:14:00 and Ben 1:12:00. One minute with the sample is cheaper than one wrong try.</span></p></section>
    </div>

    <div class="guide-in" x-show="at === 'fair'" x-cloak>
        <div class="habits" style="margin-top:0"><div><h3>You may use</h3><ul><li>@include('portal.i', ['i' => 'check'])Your own notes and your old code</li><li>@include('portal.i', ['i' => 'check'])The official pages of your language or library</li></ul></div>
            <div class="is-no"><h3>Not during the round</h3><ul><li>@include('portal.i', ['i' => 'x'])AI: ChatGPT, Copilot, Gemini. Your mentor here is off for you too</li><li>@include('portal.i', ['i' => 'x'])Sharing code, inputs or answers with anyone</li></ul></div></div>
        <section class="box read-page__t"><h2>Fair play is checked</h2><p>After the round your {{ $code }} is compared with everybody's, and the first ones explain their solution in a call. A place that was not fair is taken away, with its badge.</p></section>
        <section><h2 class="h2">Questions</h2><div class="box parts">
            @foreach([
                ['My internet stopped while the clock was running', 'A small input: get a new one, it counts as one wrong try. A large input: tell the team after the round, with the time it happened.'],
                ['I think my answer is right, but it was not taken', 'Look at the form first: extra lines, the start of each line, decimals. And look at the file you ran it on. Still sure? Tell the team after the round. They see your input, your output and the answer side by side.'],
                ['Rookie or Open?', 'Rookie if you are up to the chapter that the round shows. You are then ranked with other rookies only. The problems are the same.'],
                ['When is the next round?', $next ? $next->title . ': ' . $next->localStart()->format('l j F Y, H:i') . ' in Cameroon.' : 'The team announces it here and with a message, about two weeks before.'],
            ] as [$q, $a])<details><summary><b>{{ $q }}</b>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><div class="parts__in"><p>{{ $a }}</p></div></details>@endforeach
        </div></section>
    </div>

    <div class="acts guide-in__go"><button type="button" class="b b--main" x-show="next" @click="go(next); scrollTo({ top: 0, behavior: 'smooth' })">Next: <span x-text="{{ Js::from($parts) }}[next]"></span></button>
        <a class="b" :class="!next && 'b--main'" href="{{ route('rounds.' . ($warmup ? 'show' : 'index'), $warmup ? [$warmup] : []) }}">{{ $warmup ? 'Try the warm-up' : 'Back to the rounds' }}</a></div>
</div>
@endsection
