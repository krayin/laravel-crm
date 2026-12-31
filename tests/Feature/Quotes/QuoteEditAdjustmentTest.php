<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Webkul\Contact\Models\Person;
use Webkul\Product\Models\Product;
use Webkul\Quote\Models\Quote;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/**
 * The quote edit form started its adjustment field at a fixed `0.0000` instead of the stored
 * adjustment. Saving the form without retyping the adjustment cleared it and lowered the grand
 * total by that amount.
 *
 * Every quote here has one line of 2 x 100 with 10 tax and 5 discount, so its items come to
 * 200 + 10 - 5 = 205. With an adjustment of 20 the grand total is 225.
 */
uses(DatabaseTransactions::class);

function quoteAdjustmentUser(): User
{
    $role = Role::create([
        'name' => 'Quote Adjustment Role '.uniqid(),
        'description' => 'Created by the quote adjustment tests.',
        'permission_type' => 'all',
    ]);

    return User::create([
        'name' => 'Quote Adjustment User',
        'email' => 'quote-adjustment-'.uniqid().'@example.com',
        'password' => bcrypt('password'),
        'status' => 1,
        'role_id' => $role->id,
        'view_permission' => 'global',
    ]);
}

function quoteWithAdjustment(User $user, ?float $adjustment): Quote
{
    $person = Person::create([
        'name' => 'Quote Adjustment Contact '.uniqid(),
        'emails' => [['value' => uniqid().'@example.com', 'label' => 'work']],
        'user_id' => $user->id,
    ]);

    $product = Product::create([
        'sku' => 'sku-'.uniqid(),
        'name' => 'Adjustment Product',
        'price' => 100,
        'quantity' => 10,
    ]);

    $quote = Quote::create([
        'subject' => 'Adjustment check '.uniqid(),
        'user_id' => $user->id,
        'person_id' => $person->id,
        'billing_address' => [
            'address' => '1 Main Street',
            'city' => 'Springfield',
            'state' => 'ST',
            'country' => 'US',
            'postcode' => '12345',
        ],
        'expired_at' => now()->addMonth()->toDateString(),
        'sub_total' => 200,
        'tax_amount' => 10,
        'discount_amount' => 5,
        'adjustment_amount' => $adjustment,
        'grand_total' => 205 + ($adjustment ?? 0),
    ]);

    $quote->items()->create([
        'product_id' => $product->id,
        'sku' => $product->sku,
        'name' => $product->name,
        'quantity' => 2,
        'price' => 100,
        'total' => 200,
        'tax_amount' => 10,
        'discount_amount' => 5,
    ]);

    return $quote;
}

/**
 * The value the edit form's adjustment field starts with.
 */
function seededAdjustment(TestResponse $response): ?string
{
    preg_match("/adjustmentAmount:\s*'([^']*)'/", $response->getContent(), $matches);

    return $matches[1] ?? null;
}

/**
 * Save the quote the way the edit form does when only the subject is changed: every amount is
 * sent back as the form holds it, and the grand total is the items plus the adjustment field.
 */
function saveQuoteFromEditForm(User $user, Quote $quote, string $adjustment): TestResponse
{
    $item = $quote->items()->first();

    return test()->actingAs($user, 'user')->put(route('admin.quotes.update', $quote->id), [
        'subject' => 'Edited subject',
        'user_id' => $user->id,
        'person_id' => $quote->person_id,
        'billing_address' => $quote->billing_address,
        'expired_at' => $quote->expired_at->toDateString(),
        'sub_total' => 200,
        'tax_amount' => 10,
        'discount_amount' => 5,
        'adjustment_amount' => $adjustment,
        'grand_total' => 205 + (float) $adjustment,
        'items' => [$item->id => [
            'product_id' => $item->product_id,
            'name' => $item->name,
            'quantity' => 2,
            'price' => 100,
            'total' => 200,
            'discount_amount' => 5,
            'tax_amount' => 10,
            'final_total' => 205,
        ]],
    ]);
}

it('starts the edit form with the stored adjustment', function () {
    $user = quoteAdjustmentUser();

    $quote = quoteWithAdjustment($user, 20);

    $response = $this->actingAs($user, 'user')
        ->get(route('admin.quotes.edit', $quote->id))
        ->assertOk();

    expect(seededAdjustment($response))->toBe('20.0000');
});

it('keeps the adjustment and the grand total when an edited quote is saved', function () {
    $user = quoteAdjustmentUser();

    $quote = quoteWithAdjustment($user, 20);

    $adjustment = seededAdjustment(
        $this->actingAs($user, 'user')->get(route('admin.quotes.edit', $quote->id))->assertOk()
    );

    saveQuoteFromEditForm($user, $quote, $adjustment)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.quotes.index'));

    $quote->refresh();

    expect($quote->subject)->toBe('Edited subject')
        ->and((float) $quote->adjustment_amount)->toBe(20.0)
        ->and((float) $quote->grand_total)->toBe(225.0);
});

it('keeps a zero adjustment at zero', function () {
    $user = quoteAdjustmentUser();

    $quote = quoteWithAdjustment($user, 0);

    $adjustment = seededAdjustment(
        $this->actingAs($user, 'user')->get(route('admin.quotes.edit', $quote->id))->assertOk()
    );

    expect($adjustment)->toBe('0.0000');

    saveQuoteFromEditForm($user, $quote, $adjustment)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.quotes.index'));

    $quote->refresh();

    expect((float) $quote->adjustment_amount)->toBe(0.0)
        ->and((float) $quote->grand_total)->toBe(205.0);
});

it('starts the edit form at zero when the quote has no adjustment stored', function () {
    $user = quoteAdjustmentUser();

    $quote = quoteWithAdjustment($user, null);

    $response = $this->actingAs($user, 'user')
        ->get(route('admin.quotes.edit', $quote->id))
        ->assertOk();

    expect(seededAdjustment($response))->toBe('0.0000');
});

it('starts the edit form with the adjustment from a submission that failed validation', function () {
    $user = quoteAdjustmentUser();

    $quote = quoteWithAdjustment($user, 20);

    $response = $this->actingAs($user, 'user')
        ->withSession(['_old_input' => ['adjustment_amount' => '35.5']])
        ->get(route('admin.quotes.edit', $quote->id))
        ->assertOk();

    expect(seededAdjustment($response))->toBe('35.5000');
});
