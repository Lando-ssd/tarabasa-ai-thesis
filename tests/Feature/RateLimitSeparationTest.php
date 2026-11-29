<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A limit written as throttle:30,1 has no counter of its own: every such address counts into ONE bucket per person, or per
 * network for a visitor. So a few sign ins on one Wi-Fi made "create account" answer 429, and photo loads could block
 * "write activities". Every limit must name its own counter.
 */
class RateLimitSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_limit_has_a_counter_of_its_own(): void
    {
        $shared = [];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/(^throttle|ThrottleRequests):\d+,\d+$/', $middleware)) {
                    $shared[] = $route->uri().' '.$middleware;
                }
            }
        }

        $this->assertSame([], $shared);
    }

    public function test_many_sign_ins_do_not_block_creating_an_account(): void
    {
        foreach (range(1, 15) as $n) {
            $this->postJson('/api/auth/login', ['email' => "nobody{$n}@example.com", 'password' => 'wrong-password'])->assertStatus(401);
        }

        $this->postJson('/api/auth/register/parent', [])->assertStatus(422);
    }

    public function test_creating_accounts_is_still_limited(): void
    {
        foreach (range(1, 10) as $n) {
            $this->postJson('/api/auth/register/parent', [])->assertStatus(422);
        }

        $this->postJson('/api/auth/register/parent', [])->assertStatus(429);
    }
}
