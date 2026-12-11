<?php

namespace Database\Seeders;

use App\Models\UserStory;
use Illuminate\Database\Seeder;

class UserStorySeeder extends Seeder
{
    public function run(): void
    {
        $stories = [
            ['id' => 'US-01', 'title' => 'Create a customer account', 'story_text' => 'As a new visitor, I want to create an account using a unique username and password so that I can access the store as a registered customer.', 'acceptance_criteria' => ['The registration form must request a username and password.', 'A visitor providing unused credentials must be able to create an account successfully.', 'The system must reject a username that is already registered.', 'The system must prevent registration when either field is empty.', 'A successful registration must display a confirmation message.', 'A failed registration must display an understandable error message.'], 'business_rules' => ['Username must be unique.', 'Username and password are required.']],
            ['id' => 'US-02', 'title' => 'Access an existing account', 'story_text' => 'As a registered customer, I want to log in and log out securely so that I can access my account and end my session when necessary.', 'acceptance_criteria' => ['A customer must be able to log in using valid credentials.', 'Incorrect usernames or passwords must not grant access.', 'Empty login fields must be rejected.', 'After successful authentication, the navigation must reflect the authenticated state.', 'Selecting Logout must terminate the authenticated session.', 'After logout, the customer must no longer be treated as authenticated.'], 'business_rules' => ['Invalid credentials must not grant access.', 'Logout must terminate the authenticated session.']],
            ['id' => 'US-03', 'title' => 'Explore products by category', 'story_text' => 'As a customer looking for a particular type of electronic device, I want to filter the product catalog by category so that I can find relevant products without browsing unrelated items.', 'acceptance_criteria' => ['The catalog must provide Phones, Laptops and Monitors categories.', 'Selecting Phones must display products belonging to the Phones category.', 'Selecting Laptops must display products belonging to the Laptops category.', 'Selecting Monitors must display products belonging to the Monitors category.', 'Selecting Home must restore the complete product catalog.', 'Switching between categories must not require reloading the entire browser page.'], 'business_rules' => ['Category selection determines the products displayed.']],
            ['id' => 'US-04', 'title' => 'Inspect a product before purchasing', 'story_text' => 'As a customer comparing electronic devices, I want to open a product\'s dedicated page and inspect its information so that I can make an informed purchasing decision.', 'acceptance_criteria' => ['Selecting a product must open its dedicated details page.', 'The details page must display the product name.', 'The details page must display the product price.', 'The details page must display a product image and description.', 'The Add to cart action must be available from the product details page.', 'Returning to the catalog must allow the customer to continue browsing.'], 'business_rules' => ['Product information must be consistent between catalog and details views.']],
            ['id' => 'US-05', 'title' => 'Navigate through multiple catalog pages', 'story_text' => 'As a customer browsing the store, I want to move between pages of products so that I can discover products that are not displayed on the initial catalog page.', 'acceptance_criteria' => ['The catalog must provide a Next action when another product page is available.', 'Selecting Next must display the subsequent set of products.', 'Products displayed on the subsequent page must be different from those on the preceding page, where the catalog data allows it.', 'The Previous action must return the customer to the preceding product page.', 'Selecting Previous on the first page must not navigate to an invalid page.', 'Navigating between catalog pages must not unexpectedly clear the selected category.'], 'business_rules' => ['Pagination must retain the selected category when applicable.']],
        ];

        UserStory::whereNotIn('id', array_column($stories, 'id'))->delete();

        foreach ($stories as $story) {
            UserStory::updateOrCreate(['id' => $story['id']], $story + ['is_generated' => false]);
        }
    }
}
