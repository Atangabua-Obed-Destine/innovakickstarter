@extends('layouts.app')

@section('title', 'Kickstart Rounds: the guide')

@section('content')
@include('partials.track.styles')
<style>
    .kr-card { border-radius: 16px; padding: 22px; background: rgba(15, 20, 29, 0.6); border: 1px solid rgba(148, 163, 184, 0.15); }
    .kr-hero { border-color: color-mix(in srgb, var(--color-primary-500) 55%, transparent);
        background: linear-gradient(135deg, color-mix(in srgb, var(--color-primary-600) 35%, #0f141d), #0f141d); }
    .kr-step { display: flex; gap: 12px; align-items: flex-start; }
    .kr-step > b { flex: none; width: 28px; height: 28px; border-radius: 999px; display: grid; place-items: center; font-size: 13px;
        background: color-mix(in srgb, var(--color-primary-500) 25%, transparent); color: #fff; }
    .kr-pre { font-size: 12px; background: #0b0f16; border: 1px solid rgba(148, 163, 184, 0.12); border-radius: 10px; padding: 12px; overflow-x: auto; color: #d6dde8; white-space: pre; }
    .kr-toc a { color: var(--color-primary-400); }
    .kr-toc a:hover { text-decoration: underline; }
    .kr-card h2 { color: #fff; font-weight: 600; font-size: 1.15rem; }
    .kr-card h3 { color: #fff; font-weight: 600; margin-top: 1rem; }
    .kr-card p, .kr-card li { color: #c3cad6; font-size: 0.925rem; line-height: 1.6; }
    .kr-card strong { color: #fff; }
    .kr-card code { color: #e6edf6; background: rgba(148, 163, 184, 0.12); padding: 1px 5px; border-radius: 5px; font-size: 0.85em; }
    .kr-pre code { background: none; padding: 0; }
</style>
@php
    $ext = $isData ? 'csv' : 'txt';
@endphp
<div class="max-w-4xl mx-auto space-y-6">
    <div>
        <a href="{{ route('rounds.index') }}" class="text-dark-400 text-sm hover:text-white">← Kickstart Rounds</a>
        <h1 class="text-2xl font-bold text-white mt-1">📘 Kickstart Rounds: the guide</h1>
        <p class="text-dark-400 mt-1">Why rounds matter, how to become one of the fellows employers notice, and exactly what to do on the day. Written for the {{ $track->name }} track.</p>
    </div>

    <div class="kr-card kr-toc text-sm flex flex-wrap gap-x-5 gap-y-1">
        <a href="#why">Why it matters</a><a href="#become">How to stand out</a><a href="#ready">Get ready</a><a href="#day">On the day</a>
        <a href="#example">A full example</a><a href="#score">How you are ranked</a><a href="#mistakes">Common mistakes</a><a href="#fair">Fair play</a><a href="#faq">Questions</a>
    </div>

    {{-- WHY --}}
    <div id="why" class="kr-card kr-hero space-y-3">
        <h2>🌍 Why rounds matter</h2>
        <p>For 20 years, Google ran <strong>Code Jam</strong>, and for 10 years <strong>Kick Start</strong>: online rounds where people from all over the world solved problems against the clock.
            They were not only games. <strong>Google used them to find brilliant people</strong>: top Kick Start competitors could be contacted by Google for a chance to interview.
            Many engineers got their first big-company interview this way, without knowing anyone inside. Google closed these competitions in 2023, but the idea stayed:
            many companies still shortlist candidates with a timed problem-solving test before any interview.</p>
        <p><strong>Kickstart Rounds bring that same chance to I-NNOVA fellows.</strong> Same format: a few problems from easy to hard, your own input to solve, a clock, and a public ranking.
            {{ $isData ? 'For Data Science, the problems are real business questions on real-looking (and messy) data: the work a data analyst is hired to do.' : 'The problems test what employers test: reading a problem carefully, turning it into code, and getting it right under time pressure.' }}</p>
        <p>A good result shows an employer something a CV can't: <strong>you can solve a problem you have never seen, alone, on time, and explain how.</strong></p>
    </div>

    {{-- BECOME --}}
    <div id="become" class="kr-card space-y-4">
        <h2>⭐ How to become one of them</h2>
        <div class="space-y-3">
            <div class="kr-step"><b>1</b><p><strong>Do the warm-up.</strong> One easy problem, always open, never ranked. You learn the download → run → upload flow before it counts.
                @if($warmup) <a href="{{ route('rounds.show', $warmup) }}" class="text-primary-400 hover:underline">Open the warm-up →</a>@endif</p></div>
            <div class="kr-step"><b>2</b><p><strong>Practise on past rounds.</strong> Every round stays open after it ends, with its solutions and an analysis of where people lost points. Solve them without looking first.</p></div>
            <div class="kr-step"><b>3</b><p><strong>Register and compete.</strong> Rookie division if you are early in the track (same problems, ranked only against other rookies), Open for everyone else.</p></div>
            <div class="kr-step"><b>4</b><p><strong>Finish in the top 3 of your division.</strong> You get a 🥇🥈🥉 badge on your I-NNOVA profile.</p></div>
            <div class="kr-step"><b>5</b><p><strong>Explain your solution in a short call</strong> with the team: how you thought about the problem and why your code works. This is exactly what an interviewer asks.</p></div>
            <div class="kr-step"><b>6</b><p><strong>Get verified.</strong> Your verified placings are shown to employers on your I-NNOVA talent profile and on your public portfolio.</p></div>
        </div>
        <p class="text-dark-400 text-sm">You don't need to be a genius. Top competitors are people who practised: they have seen many problems, they read carefully, and they test on the sample before they download.</p>
    </div>

    {{-- READY --}}
    <div id="ready" class="kr-card space-y-3">
        <h2>🧰 Get ready (the day before)</h2>
        @if($isData)
            <ul class="list-disc ml-5 space-y-1">
                <li><strong>Pick your tool:</strong> pandas in Jupyter or Google Colab (recommended), SQL (SQLite / DB Browser), or a spreadsheet for the easy problem.</li>
                <li><strong>Check you can load a CSV and print answers.</strong> In Colab: click 📁 on the left, upload a CSV, then <code>pd.read_csv('the-file.csv')</code>.</li>
                <li><strong>Keep a starting notebook</strong> with <code>import pandas as pd</code>, loading a file, and printing lines like <code>Q1: 1234.50</code>.</li>
                <li><strong>Do the warm-up</strong> once from start to finish, upload included.</li>
                <li>Stable internet and a charged laptop. Close what you don't need.</li>
            </ul>
        @else
            <ul class="list-disc ml-5 space-y-1">
                <li><strong>A language you are comfortable with</strong> and a terminal: Node.js (<code>node -v</code>), Python (<code>python --version</code>) or PHP. Any language is allowed.</li>
                <li><strong>Check you can read a file and print to a file:</strong> <code>node solution.js input.txt &gt; output.txt</code> must create <code>output.txt</code>.</li>
                <li><strong>Keep a starting file</strong> (see the example below) that reads the input line by line and prints <code>Case #x: ...</code>.</li>
                <li><strong>Do the warm-up</strong> once from start to finish, upload included.</li>
                <li>Stable internet and a charged laptop. Close what you don't need.</li>
            </ul>
        @endif
    </div>

    {{-- DAY --}}
    <div id="day" class="kr-card space-y-4">
        <h2>🏁 On the day, step by step</h2>
        <div class="space-y-3">
            <div class="kr-step"><b>1</b><p><strong>Open the round when it starts.</strong> The problems appear at the start time, A (easiest) to D (hardest). Rookies: start with A.</p></div>
            <div class="kr-step"><b>2</b><p><strong>Read the whole statement</strong>: the input format, the output format, the limits, and the "Sample explained" part. Most wrong answers come from a sentence that was skipped.</p></div>
            <div class="kr-step"><b>3</b><p><strong>Write your code against the sample first.</strong> Download the sample, run your code on it, and compare with the sample output, line by line. <strong>Don't download your input yet.</strong></p></div>
            <div class="kr-step"><b>4</b><p><strong>Download the small input.</strong> It is made for you, and a timer starts ({{ $isData ? 'about 8 minutes' : 'about 4 minutes' }}). Run your code on it straight away and save the output to a file.</p></div>
            <div class="kr-step"><b>5</b><p><strong>Upload two things before the timer ends:</strong> your output (file or pasted) and the code {{ $isData ? 'or notebook' : '' }} you ran. The small input is judged at once: ✓ correct, or ✗ not correct.</p></div>
            <div class="kr-step"><b>6</b><p><strong>Not correct?</strong> Find the bug, then download a new small input (a different one). Each wrong try adds 4 penalty minutes, but only if you solve that problem in the end.</p></div>
            <div class="kr-step"><b>7</b><p><strong>Correct? The large input unlocks.</strong> It is bigger and has the hard cases{{ $isData ? ' (the messy data the statement lists)' : ' (big numbers, edge cases, inputs too big for a slow solution)' }}. You get <strong>one</strong> large input and it is judged when the round ends, so test your code carefully before you download it.</p></div>
            <div class="kr-step"><b>8</b><p><strong>Move on.</strong> Don't stay stuck: an easy problem solved is worth more than a hard one half-done. Come back later if you have time.</p></div>
        </div>
        <div class="grid sm:grid-cols-4 gap-3 text-sm">
            <div class="bg-dark-900/60 rounded-lg p-3"><span class="text-green-400 font-semibold">✓ Correct</span><p class="text-xs mt-1">Points added.</p></div>
            <div class="bg-dark-900/60 rounded-lg p-3"><span class="text-red-400 font-semibold">✗ Not correct</span><p class="text-xs mt-1">Fix your code, then download a new input.</p></div>
            <div class="bg-dark-900/60 rounded-lg p-3"><span class="text-amber-300 font-semibold">? Pending</span><p class="text-xs mt-1">A large input: judged when the round ends.</p></div>
            <div class="bg-dark-900/60 rounded-lg p-3"><span class="text-dark-300 font-semibold">⌛ Expired</span><p class="text-xs mt-1">No upload before the timer: counts as a wrong try.</p></div>
        </div>
    </div>

    {{-- EXAMPLE --}}
    <div id="example" class="kr-card space-y-3">
        <h2>🧪 A full example</h2>
        @if($isData)
            <p>The problem: <em>"The file <code>market.csv</code> has <code>sale_id, stall, item, amount</code>. Q1: the total amount, with 2 decimals. Q2: the number of sales. Q3: the stall with the highest total. Some rows were typed twice: count each sale once."</em></p>
            <p><strong>1. Write it against the sample</strong> (in Colab, upload the sample CSV first):</p>
            <pre class="kr-pre"><code>import pandas as pd
df = pd.read_csv('market-sample.csv')     # later: the file you download
df = df.drop_duplicates()                  # rows typed twice count once

print('Q1:', f"{df['amount'].sum():.2f}")
print('Q2:', len(df))
print('Q3:', df.groupby('stall')['amount'].sum().idxmax())</code></pre>
            <p><strong>2. Compare</strong> with the sample output in the statement: <code>Q1: 19000.00</code>, <code>Q2: 5</code>, <code>Q3: Mama Ngozi</code>. Same? Good.</p>
            <p><strong>3. Download your input</strong>, upload it to Colab, change the file name in <code>read_csv</code>, run the cell.</p>
            <p><strong>4. Upload</strong>: paste the three lines (or save them in a .txt file) and upload your notebook (<em>File → Download → .ipynb</em>) or script.</p>
            <p class="text-dark-400 text-sm">Numbers are checked to within 0.01. Text (like the stall name) must match exactly. Write numbers without spaces or thousands separators.</p>
        @else
            <p>The problem: <em>"Each basket has N products with a price and a quantity. For each basket print <code>Case #x: total</code>."</em> The input looks like this:</p>
            <div class="grid md:grid-cols-2 gap-3">
                <pre class="kr-pre"><code>2
2
rice-50kg 32000 2
sugar-1kg 900 3
1
soap-bar 350 5</code></pre>
                <pre class="kr-pre"><code>Case #1: 66700
Case #2: 1750</code></pre>
            </div>
            <p>The first line is <strong>T</strong>, the number of cases. Every round's input starts like this, and every answer line starts with <code>Case #x:</code>, x from 1.</p>
            <div class="grid md:grid-cols-2 gap-3">
                <div><p class="text-xs text-dark-400 mb-1">JavaScript (Node)</p>
                <pre class="kr-pre"><code>// node solution.js input.txt > output.txt
const fs = require('fs');
const lines = fs.readFileSync(process.argv[2], 'utf8').split('\n');
let at = 0;
const next = () => lines[at++].trim();

const T = Number(next());
for (let t = 1; t <= T; t++) {
  const n = Number(next());
  let total = 0;
  for (let i = 0; i < n; i++) {
    const [name, price, qty] = next().split(' ');
    total += Number(price) * Number(qty);
  }
  console.log(`Case #${t}: ${total}`);
}</code></pre></div>
                <div><p class="text-xs text-dark-400 mb-1">Python</p>
                <pre class="kr-pre"><code># python solution.py input.txt > output.txt
import sys
lines = open(sys.argv[1]).read().split('\n')
at = 0
def next_line():
    global at
    at += 1
    return lines[at - 1].strip()

T = int(next_line())
for t in range(1, T + 1):
    n = int(next_line())
    total = 0
    for _ in range(n):
        name, price, qty = next_line().split()
        total += int(price) * int(qty)
    print(f'Case #{t}: {total}')</code></pre></div>
            </div>
            <p><strong>Run it on the sample</strong> (<code>node solution.js sample.txt</code>) and compare with the sample output. Same? <strong>Then</strong> download your input,
                run <code>node solution.js A-small.txt &gt; output.txt</code>, and upload <code>output.txt</code> and <code>solution.js</code>.</p>
            <p class="text-dark-400 text-sm">Keep this file: only the middle part (reading one case and computing the answer) changes from problem to problem.</p>
        @endif
    </div>

    {{-- SCORE --}}
    <div id="score" class="kr-card space-y-3">
        <h2>🏆 How you are ranked</h2>
        <ul class="list-disc ml-5 space-y-1">
            <li><strong>Points first.</strong> Each input you solve gives its points (shown on the problem). Harder problems give more.</li>
            <li><strong>On a tie, time decides:</strong> the time of your last correct upload, plus <strong>4 minutes for each wrong or expired try</strong> on the problems you solved.</li>
            <li>Large inputs count only if they are correct, and you only see that when the round ends.</li>
        </ul>
        <p><strong>Example.</strong> Awa and Ben both have 37 points. Awa's last correct upload was at 1:10:00 with one wrong try: 1:14:00. Ben's was at 1:12:00 with no wrong try: 1:12:00. <strong>Ben is ahead.</strong>
            Taking a minute to test on the sample is cheaper than a wrong try.</p>
    </div>

    {{-- MISTAKES --}}
    <div id="mistakes" class="kr-card space-y-3">
        <h2>⚠️ Common mistakes</h2>
        <ul class="list-disc ml-5 space-y-1">
            @if($isData)
                <li>Running the notebook on the <strong>sample</strong> file instead of the dataset you downloaded.</li>
                <li>Not cleaning what the statement lists (duplicates, empty values, spaces and capitals in names) for the large dataset.</li>
                <li>Cleaning for one question and using the raw data for another: every answer must use the same clean table.</li>
                <li>Writing numbers as <code>19 000</code> or <code>19,000</code>, or as a percentage when a proportion was asked (or the opposite).</li>
                <li>Changing names: <code>mama ngozi</code> is not <code>Mama Ngozi</code>.</li>
            @else
                <li>Running the code on the <strong>sample</strong> file instead of the input you downloaded.</li>
                <li>Printing debug lines into the output: the judge reads every line.</li>
                <li>Forgetting <code>Case #x:</code>, or numbering cases from 0.</li>
                <li>Comparing or adding strings instead of numbers: in JavaScript <code>"900" + "3"</code> is <code>"9003"</code>.</li>
                <li>A solution that is too slow for the large input, or a 32-bit <code>int</code> that overflows (use <code>long</code> in Java/C#/C++).</li>
            @endif
            <li>Downloading the input before the code is ready: the timer runs out while you are still writing.</li>
            <li>Uploading the wrong file (the input instead of the output, or an old output).</li>
        </ul>
    </div>

    {{-- FAIR --}}
    <div id="fair" class="kr-card space-y-3">
        <h2>🤝 Fair play</h2>
        <ul class="list-disc ml-5 space-y-1">
            <li><strong>Allowed:</strong> your own notes, your past code, the official documentation of your language or library.</li>
            <li><strong>Not allowed during the round:</strong> AI tools (ChatGPT, Copilot, Gemini, the AI mentor, which is switched off for you), and sharing code, inputs or answers with anyone.</li>
            <li>Your code is compared with everyone's after the round, and top fellows explain their solution in a call before they are verified. Code you can't explain won't be verified.</li>
            <li>A placing that is found to be unfair is removed, with its badge. It's not worth it: employers check the call, not just the score.</li>
        </ul>
    </div>

    {{-- FAQ --}}
    <div id="faq" class="kr-card space-y-3">
        <h2>❓ Questions</h2>
        <h3>Which language can I use?</h3>
        <p>{{ $isData ? 'Anything: pandas, SQL, R, or a spreadsheet. You upload your answers, not your tool, plus the notebook, script or file you used.' : 'Any language. The server only compares your output with the answer: it never runs your code.' }}</p>
        <h3>My internet cut during a timer. What now?</h3>
        <p>If the small input's timer ran out, download a new one (it counts as one wrong try). If it was the large input, tell the team after the round with the time it happened.</p>
        <h3>I think my answer is right but it says ✗.</h3>
        <p>Check the format first (extra lines, <code>Case #</code>, spaces, decimals) and that you ran the code on the right file. If you still think so, tell the team after the round: they can see your input, your output and the answer side by side.</p>
        <h3>Rookie or Open?</h3>
        <p>Rookie if you are up to the chapter shown on the round (you are ranked against other rookies). Open for everyone. The problems are the same.</p>
        <h3>When are rounds?</h3>
        <p>The team announces each round on the Rounds page and with a message, with its date and start time (WAT).
            @if($next) The next one: <strong>{{ $next->title }}</strong>, {{ $next->localStart()->format('l j F Y, H:i') }} WAT.@endif</p>
    </div>

    <div class="flex flex-wrap gap-3">
        @if($warmup)<a href="{{ route('rounds.show', $warmup) }}" class="btn btn-primary">🧪 Try the warm-up</a>@endif
        <a href="{{ route('rounds.index') }}" class="btn btn-secondary">← Back to the rounds</a>
    </div>
</div>
@endsection
