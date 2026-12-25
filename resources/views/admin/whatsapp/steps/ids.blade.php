<ol class="list-decimal pl-5 space-y-1.5">
    <li>In your Meta app, open <b>WhatsApp → API Setup</b> and choose our number under <b>From</b>, not the test number of Meta.</li>
    <li>Copy the two numbers below it into these boxes. Meta may call the second one <b>WhatsApp Business Account ID</b> or <b>Messaging account ID</b>.</li>
</ol>
<form method="POST" action="{{ route('admin.whatsapp.keys') }}" class="space-y-3">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="ids">
    <div class="grid sm:grid-cols-2 gap-3">
        @include('admin.whatsapp._key', ['k' => 'whatsapp_phone_number_id', 'row' => $rows['whatsapp_phone_number_id'], 'hint' => 'For example 106540352242922'])
        @include('admin.whatsapp._key', ['k' => 'whatsapp_account_id', 'row' => $rows['whatsapp_account_id'], 'hint' => 'For example 102290129340398'])
    </div>
    <button class="btn btn-primary text-sm">Save</button>
</form>
