{{--
    How well do you know this lesson? Know it (quick checks), say it (the talk), do it (the work).
    @param array $u from UnderstandingService::forLesson()
    The talk sends an "understanding" event after each answer, so the list moves at once.
--}}
<section class="near knowit" id="understanding" x-data="{ u: {{ Js::from($u) }} }" @understanding.window="u = $event.detail">
    <h3>How well do you know this lesson?</h3>
    <p class="knowit__l" :class="'is-' + u.level" x-text="u.label"></p>
    <ul>
        <template x-for="p in u.parts" :key="p.key">
            <li :class="'is-' + p.state"><i aria-hidden="true"><svg class="i"><use :href="'#i-' + ({ ok: 'check', low: 'alert', half: 'dots' }[p.state] || 'circle')"/></svg></i><span><b x-text="p.label"></b><small x-text="p.text"></small></span></li>
        </template>
    </ul>
    <p class="faint" x-show="u.next"><a class="text-link" :href="u.next ? u.next.href : '#'" x-text="u.next ? u.next.text : ''"></a></p>
</section>
