<?php

declare(strict_types=1);

it('describes the API at /api/v1', function () {
    $this->getJson('/api/v1')
        ->assertOk()
        ->assertExactJson(['name' => 'Suki', 'version' => config('scramble.info.version'), 'docs' => url('/docs/api')]);
});

it('serves the API reference and its OpenAPI 3.1 document publicly', function () {
    config(['app.env' => 'production']);

    $this->get('/docs/api')->assertOk()->assertSee('Suki API reference');
    $this->getJson('/docs/api.json')->assertOk()->assertJsonPath('info.title', 'Suki API reference');
    expect($this->getJson('/docs/api.json')->json('openapi'))->toStartWith('3.1');
});

it('builds links from APP_URL, not from the Host header', function () {
    $app = config('app.url');

    $this->getJson('http://evil.example/api/v1')->assertOk()->assertJsonPath('docs', $app.'/docs/api');
    $this->getJson('http://evil.example/docs/api.json')->assertOk()->assertJsonPath('servers.0.url', $app.'/api/v1');
    $this->get('http://evil.example/')->assertRedirect($app.'/docs/api');
});

it('redirects / to the API reference', function () {
    $this->get('/')->assertRedirect('/docs/api');
});

it('checks the database on /up', function () {
    $this->get('/up')->assertOk();
});

it('sets security headers on API responses', function () {
    $this->getJson('/api/v1')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
        ->assertHeaderMissing('X-Powered-By')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('sets security headers on errors too', function () {
    $this->getJson('/api/v1/nope')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('lets only the API reference page load its scripts from unpkg', function () {
    expect($this->get('/docs/api')->headers->get('Content-Security-Policy'))
        ->toContain('script-src')
        ->toContain('https://unpkg.com');
});

it('sends HSTS over HTTPS in production', function () {
    config(['app.env' => 'production']);
    app()->detectEnvironment(fn () => 'production');

    $this->get('https://localhost/api/v1')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});
