<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_homepage_is_available_to_guests(): void
    {
        $response = $this->get('/');

        $response->assertOk();
    }
}
