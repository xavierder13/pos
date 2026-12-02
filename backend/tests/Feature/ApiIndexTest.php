<?php

namespace Tests\Feature;

class ApiIndexTest extends ApiTestCase
{
    private const BROWSER = ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8'];

    public function test_a_browser_gets_a_neutral_error_page_that_advertises_nothing(): void
    {
        foreach (['/', '/api', '/api/no-such-thing', '/no-such-page'] as $path) {
            $this->get($path, self::BROWSER)->assertNotFound()
                ->assertHeader('Content-Type', 'text/html; charset=utf-8')
                ->assertSee('Page not found')
                ->assertDontSee('href=', false)       // no links
                ->assertDontSee('Laravel')
                ->assertDontSee('Exception');
        }

        $this->post('/up', [], self::BROWSER)->assertStatus(405)->assertSee('Method not allowed');
    }

    public function test_api_clients_get_json_errors_with_the_message_only(): void
    {
        foreach (['/', '/api', '/api/no-such-thing'] as $path) {
            $this->getJson($path)->assertNotFound()->assertExactJson(['message' => 'Not Found.']);
            $this->get($path, ['Accept' => '*/*'])->assertNotFound()->assertExactJson(['message' => 'Not Found.']);   // curl
        }

        $this->postJson('/up')->assertStatus(405)->assertExactJson(['message' => 'Method Not Allowed.']);
    }

    public function test_the_health_check_still_answers(): void
    {
        $this->get('/up')->assertOk()->assertExactJson(['status' => 'ok']);
    }
}
