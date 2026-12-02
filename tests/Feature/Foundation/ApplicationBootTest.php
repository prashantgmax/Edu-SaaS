<?php

namespace Tests\Feature\Foundation;

use App\Support\Organization;
use Tests\TestCase;

class ApplicationBootTest extends TestCase
{
    public function test_framework_is_laravel_12(): void
    {
        $this->assertStringStartsWith('12.', app()->version());
    }

    public function test_home_page_renders_with_public_layout(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee(Organization::name('en'))
            ->assertSee(__('public.home.membership_heading'))
            ->assertSee('name="locale"', false)
            ->assertHeader('Content-Language', 'en');
    }

    public function test_health_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }
}
