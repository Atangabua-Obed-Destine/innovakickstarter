<p>Think of a PIN with 6 digits and write it down in a safe place. It protects our number: Meta asks for it when the number is moved.</p>
<form method="POST" action="{{ route('admin.whatsapp.register') }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="register">
    <div><label for="wa-pin" class="block text-dark-200 font-medium">PIN</label><input id="wa-pin" name="pin" inputmode="numeric" autocomplete="off" maxlength="6" pattern="\d{6}" required class="form-input mt-1 w-36 font-mono text-base tracking-widest" placeholder="000000"></div>
    <button class="btn btn-primary text-sm">Get the number ready</button>
</form>
@error('pin')<p class="text-red-400 text-xs">{{ $message }}</p>@enderror
<p class="text-dark-400">If Meta says that the PIN is wrong, the number has one already: use that one.</p>
