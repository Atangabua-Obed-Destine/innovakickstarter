{{-- What to have ready before a round, to tick off. The ticks stay on this device. @param bool $isData  @param ?KickstartRound $warmup  @param string $key --}}
@php
    $items = array_values(array_filter([
        $warmup ? ['I did the warm-up once, with the upload', '<a class="text-link" href="' . e(route('rounds.show', $warmup)) . '">Open the warm-up</a>'] : null,
        ...($isData ? [
            ['I can load a CSV file', 'In Google Colab: open the folder on the left, upload the file, then <code>pd.read_csv(\'the-file.csv\')</code>'],
            ['My starting notebook prints the answers', 'Lines like <code>Q1: 1234.50</code>, nothing else'],
            ['I can save my notebook as a file', 'File, Download, .ipynb. You give it back with your answers'],
        ] : [
            ['My language answers in the terminal', '<code>node -v</code>, <code>python --version</code> or <code>php -v</code>. Any language is fine'],
            ['My code can read a file and write one', '<code>node solution.js input.txt &gt; output.txt</code> makes output.txt'],
            ['My starting file is ready', 'It reads line by line and prints <code>Case #1: ...</code>. The guide has one to copy'],
        ]),
        ['Laptop charged, internet tested, a quiet place', 'And your people know that you are busy'],
    ]));
@endphp
<ul class="ready" x-data="ticks({ key: @js($key), total: {{ count($items) }} })">
    @foreach($items as $n => [$what, $how])<li><label class="tick"><input type="checkbox" :checked="has({{ $n }})" @change="set({{ $n }})"><span>{{ $what }}<small>{!! $how !!}</small></span></label></li>@endforeach
    <li class="tells is-ok" x-show="all" x-cloak>@include('portal.i', ['i' => 'check'])<span>You are ready. Sleep well before the day.</span></li>
</ul>
