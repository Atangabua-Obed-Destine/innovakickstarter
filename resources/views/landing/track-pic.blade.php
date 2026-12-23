{{-- A small product picture for each track, drawn in HTML so it stays sharp and light. --}}
@switch($slug)
    @case('software-engineering')
        <div class="ui"><p class="ui__h"><span>Nkwen Shop</span><span class="tag tone-se"><svg width="12" height="12"><use href="#i-bag"/></svg> 2 in basket</span></p>
            <div class="shop">
                <div style="--k:#7c3aed"><i><svg><use href="#i-shirt"/></svg></i><p><b>School shirt</b>4 500 F</p></div>
                <div style="--k:#0ea5e9"><i><svg><use href="#i-bag"/></svg></i><p><b>Rice 25kg</b>17 000 F</p></div>
                <div style="--k:#ec4899"><i><svg><use href="#i-phone"/></svg></i><p><b>Phone cover</b>2 000 F</p></div>
            </div></div>
        <pre class="term"><span class="b">Route</span>::<span class="y">get</span>(<span class="g">'/products'</span>, [<span class="b">Products</span>::class, <span class="g">'index'</span>]);
<span class="b">Route</span>::<span class="y">post</span>(<span class="g">'/orders'</span>, [<span class="b">Orders</span>::class, <span class="g">'store'</span>]);

$ php artisan test
<span class="g">✓</span> a customer can place an order
<span class="g">✓</span> an empty basket is refused</pre>
        @break
    @case('data-science')
        <div class="ui"><p class="ui__h"><span>Rice sold this month</span><span class="tag tone-ds">Nkwen leads</span></p></div>
        <div class="bars" style="height:150px;margin-top:0"><i style="--h:96%"></i><i style="--h:74%"></i><i style="--h:48%"></i></div>
        <div class="bars__l"><span>Nkwen</span><span>Mile 4</span><span>Bafoussam</span></div>
        <pre class="term"><span class="b">bags</span> = (sales[sales.product == <span class="g">"Rice 25kg"</span>]
        .<span class="y">groupby</span>(<span class="g">"branch"</span>).qty.<span class="y">sum</span>())
bags.<span class="y">sort_values</span>(ascending=<span class="b">False</span>).<span class="y">plot.bar</span>()</pre>
        @break
    @case('cybersecurity')
        <div class="ui"><p class="ui__h"><span>Watch Floor</span><span class="tag tone-pk">3 open alerts</span></p>
            <div class="mt"></div>
            <div class="ui__r"><i class="dot tone-pk"></i><span class="grow">42 failed logins in 5 minutes</span><span class="tag tone-cl">Investigating</span></div>
            <div class="ui__r"><i class="dot tone-cl"></i><span class="grow">Email asks staff to "confirm" a PIN</span><span class="tag tone-cl">Investigating</span></div>
            <div class="ui__r"><i class="dot tone-cy"></i><span class="grow">New admin account at 02:14</span><span class="tag tone-cy">Explained</span></div></div>
        <pre class="term">$ grep <span class="g">"Failed password"</span> auth.log | tail -3
<span class="d">02:11:08</span> Failed password for <span class="y">admin</span> from 203.0.113.24
<span class="d">02:11:09</span> Failed password for <span class="y">admin</span> from 203.0.113.24
<span class="d">02:11:11</span> Failed password for <span class="y">admin</span> from 203.0.113.24</pre>
        @break
    @default
        <div class="ui"><p class="ui__h"><span>Ops Desk</span><span class="tag tone-cl">1 ticket</span></p>
            <div class="mt"></div>
            <div class="ui__r"><i class="dot tone-cy"></i><span class="grow">Website</span><span class="dim">Healthy</span></div>
            <div class="ui__r"><i class="dot tone-cl"></i><span class="grow">Orders API: error 502 since 08:40</span><span class="tag tone-cl">You're on it</span></div>
            <div class="ui__r"><i class="dot tone-cy"></i><span class="grow">Database backup, 02:00</span><span class="dim">Done</span></div></div>
        <pre class="term">$ terraform plan
  <span class="g">+</span> aws_instance.orders_api
  <span class="g">+</span> aws_security_group.web
<span class="b">Plan:</span> 2 to add, 0 to change, 0 to destroy.</pre>
@endswitch
