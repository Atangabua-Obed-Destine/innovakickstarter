<?php

namespace Tests\Feature;

use App\Models\FapshiTransaction;
use App\Models\Fee;
use App\Models\FeePayment;
use App\Models\Notification;
use App\Models\User;
use App\Models\WeeklyStanding;
use App\Services\FeeService;
use App\Services\Integrations\IntegrationTester;
use App\Services\StandingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FapshiPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $fellow;
    protected Fee $penalty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Http::preventStrayRequests();
        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->admin->assignRole('admin');
        $this->fellow = User::factory()->create(['role' => 'fellow']);
        $this->fellow->assignRole('fellow');
        $this->penalty = $this->penaltyFor($this->fellow);

        config([
            'fapshi.enabled' => '1',
            'fapshi.environment' => 'sandbox',
            'fapshi.api_user' => 'test-user',
            'fapshi.api_key' => 'FAK_TEST_abc123',
            'fapshi.webhook_secret' => 'a-very-long-webhook-secret',
            'fapshi.surcharge_percent' => '0',
        ]);
    }

    protected function penaltyFor(User $fellow, float $amount = 500): Fee
    {
        return Fee::create([
            'reference' => app(FeeService::class)->generateFeeReference(),
            'fellow_id' => $fellow->id,
            'billable_type' => WeeklyStanding::class,
            'billable_id' => '1',
            'title' => 'Weekly bar penalty (week of 7 Dec)',
            'amount_total' => $amount,
            'amount_paid' => 0,
            'currency' => 'XAF',
            'plan_type' => Fee::PLAN_ONE_TIME,
            'first_due_date' => now()->toDateString(),
            'final_due_date' => now()->toDateString(),
            'grace_period_hours' => 0,
            'status' => Fee::STATUS_ACTIVE,
            'assigned_by' => $this->admin->id,
            'assigned_at' => now(),
        ]);
    }

    protected function fakeFapshi(array $status): void
    {
        Http::fake([
            'sandbox.fapshi.com/initiate-pay' => Http::response(['message' => 'Request successful', 'link' => 'https://checkout.fapshi.com/link/abc', 'transId' => 'TXN123', 'dateInitiated' => '2026-12-14'], 200),
            'sandbox.fapshi.com/payment-status/*' => Http::response($status, 200),
        ]);
    }

    protected function startPayment(): FapshiTransaction
    {
        $this->actingAs($this->fellow)->post(route('fees.online.pay', $this->penalty))
            ->assertRedirect('https://checkout.fapshi.com/link/abc');

        return FapshiTransaction::firstOrFail();
    }

    public function test_switched_off_shows_no_pay_button_and_refuses(): void
    {
        config(['fapshi.enabled' => '0']);

        $this->actingAs($this->fellow)->get(route('fees.show', $this->penalty))
            ->assertOk()->assertDontSee('Pay now with Mobile Money');
        $this->actingAs($this->fellow)->post(route('fees.online.pay', $this->penalty))
            ->assertRedirect(route('fees.show', $this->penalty))->assertSessionHas('warning');
        $this->assertSame(0, FapshiTransaction::count());
    }

    public function test_a_fee_under_the_fapshi_minimum_explains_why(): void
    {
        $small = $this->penaltyFor($this->fellow, 50);

        $this->actingAs($this->fellow)->get(route('fees.show', $small))->assertOk()
            ->assertDontSee('Pay now with Mobile Money')
            ->assertSee('Online payment needs at least 100 FCFA');
    }

    public function test_a_live_site_with_a_test_key_is_blocked(): void
    {
        config(['fapshi.environment' => 'live']);

        $this->actingAs($this->fellow)->get(route('fees.show', $this->penalty))->assertOk()->assertDontSee('Pay now with Mobile Money');
    }

    public function test_paying_a_penalty_credits_it_lifts_the_hold_and_is_idempotent(): void
    {
        $this->fakeFapshi(['status' => 'SUCCESSFUL', 'amount' => 500, 'revenue' => 490, 'externalId' => 'IKS-FEE-1', 'transId' => 'TXN123', 'medium' => 'orange money', 'financialTransId' => 'OP999', 'dateConfirmed' => '2026-12-14T10:00:00Z']);
        $this->assertTrue(app(StandingService::class)->onHold($this->fellow));

        $this->actingAs($this->fellow)->get(route('fees.index'))->assertOk()->assertSee('Pay with Mobile Money');
        $this->actingAs($this->fellow)->get(route('fees.show', $this->penalty))->assertOk()->assertSee('Pay 500 FCFA');
        $transaction = $this->startPayment();
        $this->assertSame('IKS-FEE-' . $transaction->id, $transaction->external_id);
        $this->assertSame('TXN123', $transaction->trans_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/initiate-pay')
            && $r['amount'] === 500 && $r['externalId'] === $transaction->external_id && $r->hasHeader('apikey', 'FAK_TEST_abc123'));

        $this->actingAs($this->fellow)->get(route('fees.online.return', $transaction))
            ->assertOk()->assertSee('Payment received')->assertSee('The hold is lifted');

        $this->assertSame('successful', $transaction->fresh()->status);
        $this->assertSame(Fee::STATUS_PAID, $this->penalty->fresh()->status);
        $payment = FeePayment::sole();
        $this->assertSame(FeePayment::SOURCE_ONLINE, $payment->source);
        $this->assertSame(FeePayment::STATUS_VERIFIED, $payment->status);
        $this->assertSame(FeePayment::METHOD_ORANGE_MONEY, $payment->method);
        $this->assertSame('TXN123', $payment->reference);
        $this->assertNotNull($payment->receipt_number);
        $this->assertFalse(app(StandingService::class)->onHold($this->fellow));
        $this->assertSame(1, Notification::where('user_id', $this->fellow->id)->where('title', '✅ Payment received')->count());

        // Webhook and reconcile arriving afterwards change nothing.
        $this->postJson(route('payments.fapshi.webhook'), ['transId' => 'TXN123', 'status' => 'SUCCESSFUL'], ['x-wh-secret' => 'a-very-long-webhook-secret'])->assertOk();
        $this->artisan('fapshi:reconcile', ['--minutes' => 0])->assertSuccessful();
        app(\App\Services\Payment\FeeGatewayPayment::class)->confirm($transaction->fresh(), ['status' => 'SUCCESSFUL', 'amount' => 500, 'externalId' => $transaction->external_id]);
        $this->assertSame(1, FeePayment::count());
        $this->assertSame(1, Notification::where('user_id', $this->fellow->id)->where('title', '✅ Payment received')->count());
        // The receipt opens for the fellow.
        $this->actingAs($this->fellow)->get(route('fees.receipt', $payment))->assertOk()->assertSee('Paid online');
    }

    public function test_tapping_twice_reuses_the_open_link(): void
    {
        $this->fakeFapshi(['status' => 'CREATED']);
        $this->startPayment();
        $this->startPayment();

        $this->assertSame(1, FapshiTransaction::count());
        Http::assertSentCount(1);
    }

    public function test_commission_is_added_when_passed_on(): void
    {
        config(['fapshi.surcharge_percent' => '3']);
        $this->fakeFapshi(['status' => 'SUCCESSFUL', 'amount' => 515, 'externalId' => 'IKS-FEE-1']);

        $this->actingAs($this->fellow)->get(route('fees.show', $this->penalty))->assertSee('Pay 515 FCFA')->assertSee('15 FCFA payment commission');
        $transaction = $this->startPayment();
        app(\App\Services\Payment\FeeGatewayPayment::class)->syncFromProvider($transaction);

        // The fee is credited its 500, not the 515 that included the commission.
        $this->assertSame(500.0, (float) FeePayment::sole()->amount);
        $this->assertSame(Fee::STATUS_PAID, $this->penalty->fresh()->status);
    }

    public function test_underpayment_is_flagged_not_credited(): void
    {
        $this->fakeFapshi(['status' => 'SUCCESSFUL', 'amount' => 100, 'externalId' => 'IKS-FEE-1']);
        $transaction = $this->startPayment();

        app(\App\Services\Payment\FeeGatewayPayment::class)->syncFromProvider($transaction);

        $this->assertSame('mismatched', $transaction->fresh()->status);
        $this->assertSame(0, FeePayment::count());
        $this->assertTrue(app(StandingService::class)->onHold($this->fellow));
    }

    public function test_a_fee_waived_meanwhile_makes_the_payment_refundable(): void
    {
        $this->fakeFapshi(['status' => 'SUCCESSFUL', 'amount' => 500, 'externalId' => 'IKS-FEE-1']);
        $transaction = $this->startPayment();
        app(FeeService::class)->waiveFee($this->penalty, $this->admin, 'Was ill');

        app(\App\Services\Payment\FeeGatewayPayment::class)->syncFromProvider($transaction);

        $this->assertSame('refundable', $transaction->fresh()->status);
        $this->assertSame(0, FeePayment::count());
        $this->actingAs($this->admin)->get(route('admin.fees.online', ['status' => 'attention']))->assertOk()->assertSee('Refund due');
    }

    public function test_webhook_needs_the_secret_and_its_claims_are_not_trusted(): void
    {
        // Fapshi itself still says PENDING, whatever the webhook body claims.
        $this->fakeFapshi(['status' => 'PENDING', 'amount' => 500, 'externalId' => 'IKS-FEE-1']);
        $transaction = $this->startPayment();

        $this->postJson(route('payments.fapshi.webhook'), ['transId' => 'TXN123', 'status' => 'SUCCESSFUL'])->assertStatus(403);
        $this->postJson(route('payments.fapshi.webhook'), ['transId' => 'TXN123', 'status' => 'SUCCESSFUL'], ['x-wh-secret' => 'wrong'])->assertStatus(403);
        $this->postJson(route('payments.fapshi.webhook'), ['transId' => 'TXN123', 'status' => 'SUCCESSFUL'], ['x-wh-secret' => 'a-very-long-webhook-secret'])
            ->assertOk()->assertJson(['status' => 'pending']);

        $this->assertSame('pending', $transaction->fresh()->status);
        $this->assertSame(0, FeePayment::count());
    }

    public function test_reconcile_credits_a_payment_whose_webhook_never_came(): void
    {
        $this->fakeFapshi(['status' => 'SUCCESSFUL', 'amount' => 500, 'externalId' => 'IKS-FEE-1']);
        $transaction = $this->startPayment();

        $this->artisan('fapshi:reconcile', ['--minutes' => 0])->assertSuccessful();

        $this->assertSame('successful', $transaction->fresh()->status);
        $this->assertSame(Fee::STATUS_PAID, $this->penalty->fresh()->status);
    }

    public function test_failed_payment_lets_the_fellow_try_again(): void
    {
        $this->fakeFapshi(['status' => 'FAILED', 'amount' => 500, 'externalId' => 'IKS-FEE-1']);
        $transaction = $this->startPayment();

        $this->actingAs($this->fellow)->get(route('fees.online.return', $transaction))
            ->assertOk()->assertSee('did not go through')->assertSee('Try again');
        $this->assertSame('failed', $transaction->fresh()->status);
        $this->assertSame(Fee::STATUS_ACTIVE, $this->penalty->fresh()->status);
    }

    public function test_another_fellow_cannot_pay_or_see_the_payment(): void
    {
        $this->fakeFapshi(['status' => 'CREATED']);
        $transaction = $this->startPayment();
        $other = User::factory()->create(['role' => 'fellow']);
        $other->assignRole('fellow');

        $this->actingAs($other)->post(route('fees.online.pay', $this->penalty))->assertForbidden();
        $this->actingAs($other)->get(route('fees.online.return', $transaction))->assertNotFound();
    }

    public function test_integration_tester_checks_keys_with_balance(): void
    {
        Http::fake(['sandbox.fapshi.com/balance' => Http::response(['service' => 'IKS fees', 'balance' => 1500, 'currency' => 'XAF'], 200)]);
        $tester = app(IntegrationTester::class);

        $mismatch = $tester->run('fapshi', ['fapshi_environment' => 'live', 'fapshi_api_user' => 'u', 'fapshi_api_key' => 'FAK_TEST_x']);
        $this->assertSame('error', $mismatch['status']);

        $ok = $tester->run('fapshi', ['fapshi_enabled' => '1', 'fapshi_environment' => 'sandbox', 'fapshi_api_user' => 'u', 'fapshi_api_key' => 'FAK_TEST_x', 'fapshi_webhook_secret' => 'secret-secret-secret']);
        $this->assertSame('ok', $ok['status']);
        $this->assertContains('Service: IKS fees', $ok['details']);

        $this->actingAs($this->admin)->get(route('admin.integrations.index'))->assertOk()->assertSee('Fapshi (Mobile Money)')->assertSee(route('payments.fapshi.webhook'));
    }

    /** Fapshi fake that hands out a new transId per payment and confirms whatever amount was asked. */
    protected function fakeFapshiPerPayment(): void
    {
        $n = 0;
        $asked = [];
        Http::fake(function (HttpRequest $r) use (&$n, &$asked) {
            if (str_ends_with($r->url(), '/initiate-pay')) {
                $n++;
                $asked['TXN' . $n] = [$r['amount'], $r['externalId']];

                return Http::response(['message' => 'Request successful', 'link' => 'https://checkout.fapshi.com/link/' . $n, 'transId' => 'TXN' . $n], 200);
            }
            $id = basename(parse_url($r->url(), PHP_URL_PATH));
            [$amount, $external] = $asked[$id];

            return Http::response(['status' => 'SUCCESSFUL', 'amount' => $amount, 'externalId' => $external, 'transId' => $id, 'medium' => 'mobile money'], 200);
        });
    }

    public function test_a_fellow_can_pay_part_of_a_fee_and_the_rest_later(): void
    {
        $this->fakeFapshiPerPayment();
        $penalty = $this->penaltyFor($this->fellow, 1000);
        $this->penalty->delete();

        $this->actingAs($this->fellow)->get(route('fees.show', $penalty))->assertOk()
            ->assertSee('only part of it now', false)->assertSee('How much do you want to pay now?')
            ->assertSee('Half: 500')->assertSee('Pay 1,000 FCFA');

        $this->actingAs($this->fellow)->post(route('fees.online.pay', $penalty), ['amount' => '400'])
            ->assertRedirect('https://checkout.fapshi.com/link/1');
        $first = FapshiTransaction::sole();
        $this->assertSame(400.0, (float) $first->fee_amount);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/initiate-pay') && $r['amount'] === 400);

        $this->actingAs($this->fellow)->get(route('fees.online.return', $first))->assertOk()
            ->assertSee('Payment received')->assertSee('600 FCFA')->assertSee('The hold stays until the whole penalty is paid');
        $penalty->refresh();
        $this->assertSame(Fee::STATUS_PARTIALLY_PAID, $penalty->status);
        $this->assertSame(600.0, (float) $penalty->balance);
        $this->assertTrue(app(StandingService::class)->onHold($this->fellow));
        $this->assertStringContainsString('600 FCFA is still left', Notification::where('user_id', $this->fellow->id)->latest('id')->value('message'));

        // The rest, in a second payment.
        $this->actingAs($this->fellow)->get(route('fees.show', $penalty))->assertOk()->assertSee('Pay 600 FCFA');
        $this->actingAs($this->fellow)->post(route('fees.online.pay', $penalty), ['amount' => '600'])
            ->assertRedirect('https://checkout.fapshi.com/link/2');
        $second = FapshiTransaction::latest('id')->first();
        app(\App\Services\Payment\FeeGatewayPayment::class)->syncFromProvider($second);

        $this->assertSame(Fee::STATUS_PAID, $penalty->fresh()->status);
        $this->assertSame(2, FeePayment::where('fee_id', $penalty->id)->count());
        $this->assertFalse(app(StandingService::class)->onHold($this->fellow));
    }

    public function test_part_payment_amounts_that_cannot_work_are_refused(): void
    {
        $this->fakeFapshi(['status' => 'CREATED']);

        foreach ([
            '50' => 'The smallest online payment is 100 FCFA',
            '600' => 'That is more than you owe',
            '450' => 'too little to pay online later',
        ] as $amount => $why) {
            $this->actingAs($this->fellow)->post(route('fees.online.pay', $this->penalty), ['amount' => $amount])
                ->assertRedirect(route('fees.show', $this->penalty))
                ->assertSessionHas('warning', fn ($w) => str_contains($w, $why));
        }
        $this->actingAs($this->fellow)->post(route('fees.online.pay', $this->penalty), ['amount' => '1 000.5'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, FapshiTransaction::count());
        Http::assertNothingSent();
    }
}
