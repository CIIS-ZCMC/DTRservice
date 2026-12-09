<?php

beforeEach(function () {
    config(['dtr.web_password' => 'secret-dtr-pass']);
});

it('shows the password gate and hides management links on home when locked', function () {
    $response = $this->get('/');

    $response->assertOk();
    $response->assertSee('Session Access Required');
    $response->assertDontSee('Employees Biometric');
    $response->assertDontSee('Biometric Devices');
    $response->assertDontSee('Device Log Alert');
    $response->assertDontSee('Log Viewer');
    $response->assertDontSee('HRBLIZ Biometrics Merge');
    $response->assertDontSee('UMIS to HRBLIZ Punch');
});

it('redirects protected web links to home when session is locked', function (string $uri) {
    $response = $this->get($uri);

    $response->assertRedirect(route('home'));
    $response->assertSessionHas('lock_notice');
    $response->assertSessionHas('dtr_intended_url');
})->with([
    '/devices',
    '/biometrics',
    '/logs',
    '/logs/alert',
    '/biometrics/hrbliz',
    '/hrbliz-punch',
]);

it('returns 401 json for protected routes when requested as json while locked', function () {
    $response = $this->getJson('/logs/view');

    $response->assertUnauthorized();
    $response->assertJson(['success' => false]);
});

it('rejects an incorrect password', function () {
    $response = $this->post(route('session.unlock'), [
        'password' => 'wrong-password',
    ]);

    $response->assertRedirect(route('home'));
    $response->assertSessionHasErrors('password');
    expect(session('dtr_unlocked'))->not->toBeTrue();
});

it('unlocks the session with the correct password and reveals home links', function () {
    $unlock = $this->post(route('session.unlock'), [
        'password' => 'secret-dtr-pass',
    ]);

    $unlock->assertRedirect(route('home'));

    $home = $this->get('/');
    $home->assertOk();
    $home->assertSee('Employees Biometric');
    $home->assertSee('Biometric Devices');
    $home->assertSee('Device Log Alert');
    $home->assertSee('Log Viewer');
    $home->assertSee('HRBLIZ Biometrics Merge');
    $home->assertSee('UMIS to HRBLIZ Punch');
    $home->assertSee('Lock Session');
});

it('redirects to the intended protected url after unlocking', function () {
    $this->get('/logs')->assertRedirect(route('home'));

    $unlock = $this->post(route('session.unlock'), [
        'password' => 'secret-dtr-pass',
    ]);

    $unlock->assertRedirect(route('logs.index'));
});

it('locks the session again when posting to session.lock', function () {
    $this->post(route('session.unlock'), [
        'password' => 'secret-dtr-pass',
    ])->assertRedirect(route('home'));

    $lock = $this->post(route('session.lock'));
    $lock->assertRedirect(route('home'));
    $lock->assertSessionHas('lock_status', 'Session locked.');

    $this->get('/devices')->assertRedirect(route('home'));
});

it('keeps zkteco iclock device push endpoint accessible without session password', function () {
    $response = $this->get('/iclock/cdata');

    expect($response->status())->not->toBe(302);
    expect($response->status())->not->toBe(401);
});

it('allows accessing home and protected links when loaded inside an iframe', function () {
    $home = $this->withHeaders(['Sec-Fetch-Dest' => 'iframe'])->get('/');
    $home->assertOk();
    $home->assertSee('Employees Biometric');
    $home->assertDontSee('Session Access Required');

    $logs = $this->withHeaders(['Sec-Fetch-Dest' => 'iframe'])->get('/logs');
    expect($logs->status())->not->toBe(302);
    expect($logs->status())->not->toBe(401);
});

it('allows embedded iframe requests over plain http where sec-fetch-dest is omitted', function () {
    $response = $this->get('/logs?embed=1');

    expect($response->status())->not->toBe(302);
    expect($response->status())->not->toBe(401);
});

it('does not allow bypassing the lock in a normal browser tab using embed=1 query param', function () {
    $response = $this->withHeaders(['Sec-Fetch-Dest' => 'document'])->get('/logs?embed=1');

    $response->assertRedirect(route('home'));
});

it('allows ajax subrequests from an embedded iframe page even without session cookie', function () {
    $response = $this->withHeaders([
        'Sec-Fetch-Dest' => 'empty',
        'Referer' => 'http://localhost:8000/logs?embed=1',
    ])->getJson('/logs/view');

    expect($response->status())->not->toBe(401);
    expect($response->status())->not->toBe(302);
});
