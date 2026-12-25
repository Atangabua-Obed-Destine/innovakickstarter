<ol class="list-decimal pl-5 space-y-1.5">
    <li>In your Meta app open <b>App settings → Basic</b> and paste the two addresses below.</li>
    <li>Category: <b>Education</b>. Icon: <a class="text-primary-400 hover:underline" href="{{ asset('pwa/icon-512.png') }}" download="kickstarter-icon.png">save this picture</a> and upload it.</li>
    <li>Save, then press <b>Publish</b> (or switch <b>App mode</b> from Development to Live). Before that, the answers of people do not reach us.</li>
</ol>
<div>
    @include('admin.whatsapp._copy', ['label' => 'Privacy policy URL', 'text' => route('privacy')])
    @include('admin.whatsapp._copy', ['label' => 'Data deletion instructions URL', 'text' => route('privacy') . '#delete'])
</div>
