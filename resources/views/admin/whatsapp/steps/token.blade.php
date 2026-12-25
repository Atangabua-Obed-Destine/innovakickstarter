<ol class="list-decimal pl-5 space-y-1.5">
    <li>Open <a class="text-primary-400 hover:underline" target="_blank" rel="noopener noreferrer" href="https://business.facebook.com/settings/system-users">the settings of your business portfolio</a>: <b>Users → System users → Add</b>.</li>
    <li>Name: <b>kickstarter</b>. Role: <b>Admin</b>. Press <b>Create system user</b>.</li>
    <li>Press <b>Assign assets</b>. Give it the app and the WhatsApp account, each with <b>full control</b>. If you see a separate <b>Messaging account</b>, give it that one too.</li>
    <li>Press <b>Generate token</b> and choose the app. Expiry: <b>Never</b>, or the longest you can choose.</li>
    <li>Tick <b>whatsapp_business_messaging</b> and <b>whatsapp_business_management</b>, and generate it.</li>
    <li>Copy it at once: Meta shows it only one time.</li>
</ol>
<form method="POST" action="{{ route('admin.whatsapp.keys') }}" class="space-y-3">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="token">
    @include('admin.whatsapp._key', ['k' => 'whatsapp_token', 'row' => $rows['whatsapp_token'], 'hint' => 'EAA…'])
    <button class="btn btn-primary text-sm">Save and test</button>
</form>
@if(!empty($phone['ok']))
    <p class="text-green-400">Meta answers. Our number: {{ $phone['number'] ?? 'unknown' }}@if(!empty($phone['name'])), shown as "{{ $phone['name'] }}"@endif.</p>
    @if(($phone['name_status'] ?? '') === 'DECLINED')<p class="text-amber-300">Meta refused the display name. Choose another one in WhatsApp Manager → Phone numbers. When Meta has approved the new name, press "Get the number ready" in step 5 again, with the same PIN.</p>
    @elseif(($phone['name_status'] ?? '') === 'PENDING_REVIEW')<p class="text-dark-400">Meta still checks the display name. You can go on meanwhile.</p>@endif
@elseif(!empty($phone['why']))
    <p class="text-red-300">{{ $phone['why'] }}</p>
@endif
<p class="text-dark-400">Keep this key secret: whoever has it can write in our name. It is stored encrypted, and this page never shows it again.</p>
