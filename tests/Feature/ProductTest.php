<?php

namespace Tests\Feature;

use App\Models\Product;
use PHPUnit\Framework\Attributes\Test;

/** The price list: everybody reads it, admins change it. */
class ProductTest extends CrmTestCase
{
    #[Test]
    public function everybody_finds_products_with_their_price(): void
    {
        Product::create(['name' => 'Office desk', 'unit_price' => 34050]);
        Product::create(['name' => 'Chair', 'unit_price' => 9900]);

        $this->as($this->rep)->getJson('/api/products?search=desk')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Office desk')
            ->assertJsonPath('data.0.unit_price', '340.50');
    }

    #[Test]
    public function an_admin_adds_changes_and_deletes_a_product(): void
    {
        $this->as($this->admin);
        $id = $this->postJson('/api/products', ['name' => 'Desk', 'unit_price' => '340.5'])->assertCreated()->json('data.id');

        $this->putJson("/api/products/{$id}", ['name' => 'Desk', 'unit_price' => '350'])->assertOk()->assertJsonPath('data.unit_price', '350.00');
        $this->postJson('/api/products', ['name' => 'Desk', 'unit_price' => '1'])->assertJsonValidationErrors('name');

        $this->deleteJson("/api/products/{$id}")->assertNoContent();
        $this->assertDatabaseEmpty('products');
    }

    #[Test]
    public function nobody_else_changes_the_price_list(): void
    {
        $product = Product::create(['name' => 'Desk', 'unit_price' => 100]);

        foreach ([$this->rep, $this->manager] as $user) {
            $this->as($user)->postJson('/api/products', ['name' => 'Chair', 'unit_price' => '1'])->assertForbidden();
            $this->putJson("/api/products/{$product->id}", ['name' => 'Chair', 'unit_price' => '1'])->assertForbidden();
            $this->deleteJson("/api/products/{$product->id}")->assertForbidden();
        }

        $this->assertSame('Desk', Product::sole()->name);
    }
}
