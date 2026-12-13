<?php

namespace Tests\Feature;

use App\Enums\CategoryType;
use App\Models\CategoryTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_category_endpoints(): void
    {
        $category = CategoryTransaction::factory()->create();

        $this->get(route('categories.index'))->assertRedirect(route('login'));
        $this->post(route('categories.store'), [])->assertRedirect(route('login'));
        $this->put(route('categories.update', $category), [])->assertRedirect(route('login'));
        $this->delete(route('categories.destroy', $category))->assertRedirect(route('login'));
    }

    public function test_new_user_receives_default_categories_automatically(): void
    {
        $user = User::factory()->create();

        $expectedDefaults = ['Gajian', 'Makanan', 'Minuman', 'Belanja', 'Kostan', 'Transportasi', 'Service'];

        $this->assertSame(count($expectedDefaults), $user->categories()->count());

        foreach ($expectedDefaults as $name) {
            $this->assertDatabaseHas('category_transactions', [
                'user_id' => $user->id,
                'name' => $name,
            ]);
        }

        $response = $this->actingAs($user)->get(route('categories.index'));
        $response->assertOk();
        foreach ($expectedDefaults as $name) {
            $response->assertSee($name);
        }
    }

    public function test_categories_page_displays_only_authenticated_users_categories(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        CategoryTransaction::factory()->for($otherUser)->create([
            'name' => 'Secret Other Category',
            'type' => CategoryType::Expense,
            'icon' => 'bi-tag',
        ]);

        $response = $this->actingAs($user)->get(route('categories.index'));

        $response->assertOk();
        $response->assertSee('Makanan');
        $response->assertDontSee('Secret Other Category');
    }

    public function test_user_can_create_a_category_with_selected_logo(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('categories.store'), [
            'name' => 'Kesehatan',
            'type' => CategoryType::Expense->value,
            'icon' => 'bi-heart-pulse',
            'note' => 'Obat & klinik',
        ]);

        $response->assertRedirect(route('categories.index'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('category_transactions', [
            'user_id' => $user->id,
            'name' => 'Kesehatan',
            'type' => 'expense',
            'icon' => 'bi-heart-pulse',
            'note' => 'Obat & klinik',
        ]);
    }

    public function test_category_creation_validates_inputs_and_disallowed_icons(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('categories.index'))
            ->post(route('categories.store'), [
                'name' => '',
                'type' => 'transfer',
                'icon' => 'bi-not-a-valid-icon',
            ]);

        $response->assertRedirect(route('categories.index'));
        $response->assertSessionHasErrors(['name', 'type', 'icon']);
    }

    public function test_user_can_update_their_own_category_including_logo(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->where('name', 'Makanan')->firstOrFail();

        $response = $this->actingAs($user)->put(route('categories.update', $category), [
            'name' => 'Kuliner & Jajan',
            'type' => CategoryType::Expense->value,
            'icon' => 'bi-cart',
            'note' => 'Makan di luar & jajan',
        ]);

        $response->assertRedirect(route('categories.index'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('category_transactions', [
            'id' => $category->id,
            'name' => 'Kuliner & Jajan',
            'icon' => 'bi-cart',
            'note' => 'Makan di luar & jajan',
        ]);
    }

    public function test_user_cannot_update_or_delete_another_users_category(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $category = $owner->categories()->where('name', 'Gajian')->firstOrFail();

        $this->actingAs($intruder)
            ->put(route('categories.update', $category), [
                'name' => 'Hacked',
                'type' => CategoryType::Income->value,
                'icon' => 'bi-tag',
            ])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete(route('categories.destroy', $category))
            ->assertForbidden();

        $this->assertDatabaseHas('category_transactions', [
            'id' => $category->id,
            'name' => 'Gajian',
        ]);
    }

    public function test_user_can_delete_their_own_category_without_transactions(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->where('name', 'Service')->firstOrFail();

        $response = $this->actingAs($user)->delete(route('categories.destroy', $category));

        $response->assertRedirect(route('categories.index'));
        $response->assertSessionHas('status');
        $this->assertDatabaseMissing('category_transactions', ['id' => $category->id]);
    }

    public function test_user_cannot_delete_category_that_has_transactions(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->where('name', 'Makanan')->firstOrFail();

        DB::table('transactions')->insert([
            'user_id' => $user->id,
            'wallet_id' => 1,
            'type_transaction_id' => 1,
            'category_transaction_id' => $category->id,
            'amount' => 25000,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)->delete(route('categories.destroy', $category));

        $response->assertRedirect(route('categories.index'));
        $response->assertSessionHasErrors('category');
        $this->assertDatabaseHas('category_transactions', ['id' => $category->id]);
    }
}
