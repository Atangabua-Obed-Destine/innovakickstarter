{{-- The privacy page. Every sentence was checked against the code on 25 December 2026: change it here when the platform changes.
     Meta asks for this address, and for #delete, before WhatsApp can be switched on. --}}
@extends('layouts.door')

@section('title', 'Privacy')
@section('description', 'What I-NNOVA Kickstarter keeps about you, what it is used for, who can see it, and how to have it deleted.')
@section('side') @guest<a class="btn btn--s btn--soft" href="{{ route('login') }}">Sign in</a>@endguest @endsection

@php
    $org = \App\Models\AdminSetting::get('company_name', 'I-NNOVA CMR');
    $mail = (string) \App\Models\AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com');
    $place = (string) \App\Models\AdminSetting::get('attestation_org_address', 'Bamenda, Cameroon');
    // The companies that are connected right now, by name.
    $ai = collect(\App\Services\Ai\AiProvider::chain())->map(fn ($p) => \App\Services\Ai\AiProvider::label($p))->join(', ', ' and ') ?: 'an AI company';
    $voice = filled(\App\Services\Ai\AiProvider::key('groq'));
@endphp

@section('content')
<article class="solo solo--wide text">
    <h1 class="h2">Privacy</h1>
    <p class="hint">Last changed on 25 December 2026</p>

    <p class="lead">I-NNOVA Kickstarter (IKS) is an internship and training platform of {{ $org }}, {{ $place }}. This page says what we keep about you and what happens with it.</p>

    <ul>
        <li>We do not sell your details and there is no advertising on the platform.</li>
        <li>We do not use tools that follow you around the internet.</li>
        <li>You decide whether employers can open your page.</li>
        <li>Automatic messages come to your WhatsApp only if you said yes, or as a short answer when you write to us.</li>
        <li>You can ask us for a copy of your details, for a correction, or to delete your account.</li>
    </ul>

    <h2 class="h4">What we keep</h2>
    <ul>
        <li><b>Your account:</b> name, email, password (scrambled, so nobody can read it), phone number, and what you add yourself, such as a photo, your town, a text about you and your links.</li>
        <li><b>Your application:</b> how you join, your school or company, your student number, your dates, your goals, the name and contact of your supervisor, and your internship letter if you send one.</li>
        <li><b>Your work:</b> what you write, the links and files you hand in, your answers, scores and comments, your practice, your typing results and the days on which you were active.</li>
        <li><b>Interviews and speaking exercises:</b> your answers as text, how long they took, scores and comments. In a mock interview we also note when you leave the page or the full screen, when you paste text, and how many keys you press. There is no camera in mock interviews with the computer, and we do not keep the sound of your voice. An interview with a mentor can be a video call.</li>
        <li><b>Attendance:</b> when you come and go. The camera of your phone is used only to read the code at the door; no picture is kept.</li>
        <li><b>Payments:</b> your fees, the amounts, the payment number and the receipts you upload.</li>
        <li><b>Messages:</b> your questions to the team, our answers, your chats with the AI mentor, and notes of the team about your internship.</li>
        <li><b>Technical details:</b> your internet address (IP), the kind of browser and the time when you sign in. We use them to protect accounts.</li>
    </ul>

    <h2 class="h4">What we use it for</h2>
    <p>To decide about your application, to run your internship, to check your work and help you, to plan interviews, to handle fees, to write your certificates and your attestation, to show your page to employers who look for people, if that is switched on in your profile, and to give a chosen answer to the company that set the task. The team can call you or write to you about these things. We use your details for nothing else.</p>

    <h2 class="h4" id="whatsapp">WhatsApp</h2>
    <p>If you say yes, I-NNOVA sends you messages on WhatsApp about your application, your work, your interviews, your fees, and messages from the team. An evening reminder comes only if you ask for it. They come from an automatic system of WhatsApp for companies, which belongs to Meta.</p>
    <ul>
        <li>Meta receives your number and the text of the message: for example your first name, the title of your work, or the time of an interview.</li>
        <li>When you write to our number, your message comes to the I-NNOVA team, and somebody from the team answers. We do not download photos, files or voice messages from the chat.</li>
        <li>We see whether a message arrived, whether it was read, and whether you pressed its button.</li>
        <li>You can stop at any time: write <b>STOP</b> in the chat, or switch it off in your profile. We never share your number for advertising.</li>
        <li>We delete these messages from our platform after {{ config('whatsapp.keep_months') }} months.</li>
    </ul>

    <h2 class="h4">Who can see it</h2>
    <ul>
        <li><b>The I-NNOVA team</b> sees what it needs to run your internship. An administrator can open your account to help you.</li>
        <li><b>Mentors</b> see your profile and your recent work when they interview you.</li>
        <li><b>Other fellows</b> see your first name, your photo and some of what you achieved. You can switch most of this off on the Community page. A fellow who reviews your work sees that work, a study partner sees your name and email, and the members of your pod see your full name. In lessons done together, your review partner and your squad see your full name and the link to your GitHub page. The results of a Kickstart Round show full names.</li>
        <li><b>Everybody on the internet</b> can open your page if you finished your application and the box "Employers can open this page" is ticked in your profile. It shows your name, photo, town, links, approved work and scores. It never shows your phone number or your email. You can close it at any time in your profile.</li>
        <li><b>Employers with an account at I-NNOVA</b> can search the open pages. They also see your email address there, so they can write to you. Employers may pay I-NNOVA for such an account. If you answer a task of a company and the team chooses your answer, that company gets your name and your answer, also when your page is closed.</li>
        <li><b>A client whose app you test:</b> if you join such a test, people of that client can see your name, the Google address you use for the test, your progress, the phone number of your test payments, and your reports.</li>
        <li><b>Whoever has the link or code</b> of a certificate, an attestation or a receipt can check that it is real. The page shows your name and what stands on the document, for example your scores and attendance, or the amount you paid.</li>
    </ul>

    <h2 class="h4">Companies that help us</h2>
    <p>Some parts of the platform are done by other companies. They receive only what their part needs, and they work under their own privacy rules, some of them outside Cameroon.</p>
    <ul>
        <li><b>{{ $ai }}</b> (artificial intelligence): your answers and your work for comments, scores and the AI mentor. We do not add your full name, email or phone number. Please do not write private things into an answer.</li>
        @if($voice)<li><b>Groq</b> (speech to text): the recording when you speak in an exercise or an interview. It is turned into text, and we do not keep the sound. You can always type instead.</li>@endif
        <li><b>Your browser:</b> while you speak, it may turn your voice into text too. Chrome uses a service of Google for this.</li>
        <li><b>Meta</b> (WhatsApp): the automatic messages described above, only if you said yes or wrote to us there. A person of the team can also write to you on WhatsApp by hand. When you ask for help, a notice with your first name can go to the WhatsApp of the team.</li>
        <li><b>Fapshi</b> (Mobile Money): the amount and the name of the fee, if you pay online. You type your number on the page of Fapshi.</li>
        <li><b>GitHub, YouTube and the pages you link to:</b> our server opens the links you hand in, to check your work. Videos in lessons are played by YouTube.</li>
        <li><b>Google, Apple, Microsoft or Mozilla:</b> they bring reminders to your phone or computer, if you switched reminders on.</li>
        <li><b>Video calls:</b> an interview with a mentor can take place on a service such as Google Meet, which carries your voice and your picture.</li>
        <li><b>Technical suppliers:</b> some pages load parts, such as the Python for the code exercises, from public servers (jsDelivr, Cloudflare, Bunny Fonts). These see your internet address, as every website does.</li>
    </ul>

    <h2 class="h4">What a computer decides</h2>
    <p>Artificial intelligence gives comments and scores in exercises, talks and mock interviews. The work you hand in is decided by a person. The weekly bar is counted by the platform: after missed weeks it can give a warning, a fee, and a pause until the fee is settled. If another fee is still open two days after its date, the portal closes by itself until it is paid or the team gives you more time. If your internship has a last day, the portal also closes by itself after it. If you think that a result is wrong, ask the team: a person looks at it and can change it.</p>

    <h2 class="h4">Cookies</h2>
    <p>We use only the cookies that are needed: one that keeps you signed in and one that protects forms. Your browser also remembers drafts and small choices, so you do not lose your text. They stay on your device: on a shared computer, sign out and clear the browser when you leave.@if(\App\Support\Portals::on()) The portal and the pages of the team each have their own sign-in: sign out at each one you used.@endif</p>

    <h2 class="h4">How long we keep it</h2>
    <p>We keep your account and your work during your internship and afterwards, so that your certificate and your attestation can still be checked years later. We delete them earlier if you ask us.</p>

    <h2 class="h4" id="delete">Copy, correction, deletion</h2>
    <p>You can change most of your details yourself in your profile. For everything else, write to <a class="link" href="mailto:{{ $mail }}?subject=My%20details%20on%20IKS">{{ $mail }}</a> from the email address of your account, and say what you want:</p>
    <ul>
        <li><b>a copy</b> of what we keep about you,</li>
        <li><b>a correction</b> of something that is wrong,</li>
        <li><b>the deletion</b> of your account and your details, or only of your WhatsApp number and messages.</li>
    </ul>
    <p>We answer within 30 days. After a deletion your certificates and receipts can no longer be checked online. An attestation that you already received can still be checked, unless you ask us to remove it too. We keep only what we must keep, such as records of payments, and copies for emergencies (backups) for some more time.</p>

    <h2 class="h4">Questions</h2>
    <p>Write to <a class="link" href="mailto:{{ $mail }}">{{ $mail }}</a>. If this page changes, the date at the top changes too. If something important changes for you, we tell you in your account.</p>
</article>
@endsection
