{{-- The email stays in the browser (session storage) until the sign-up page reads it: it never appears in an address or a log. --}}
<form class="join" action="{{ route('register') }}" method="GET" data-join>
    <div class="join__field"><input type="email" id="{{ $id }}" autocomplete="email" placeholder="you@example.com" maxlength="190"><label for="{{ $id }}">Enter your email</label></div>
    <button type="submit" class="btn btn--main">Apply as a fellow</button>
</form>
