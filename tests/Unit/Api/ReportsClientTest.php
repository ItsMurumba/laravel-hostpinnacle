<?php

use Itsmurumba\Hostpinnacle\Api\ReportsClient;
use Itsmurumba\Hostpinnacle\Exceptions\IsNullException;
use Itsmurumba\Hostpinnacle\Facades\Hostpinnacle as HostpinnacleFacade;
use Itsmurumba\Hostpinnacle\Hostpinnacle;
use Itsmurumba\Hostpinnacle\Models\HostpinnacleAccount;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    hostpinnacle_set_config();
});

test('reports() returns a ReportsClient', function () {
    expect((new Hostpinnacle())->reports())->toBeInstanceOf(ReportsClient::class);
});

test('status() sends post request with uuid and a date range around the send', function ($sentAt) {
    Http::fake([
        'https://api.hostpinnacle.test/reports/status' => Http::response(['response' => ['status' => 'success']], 200),
    ]);

    $response = HostpinnacleFacade::reports()->status('1234', $sentAt);

    expect($response->successful())->toBeTrue();
    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.hostpinnacle.test/reports/status'
            && $request->method() === 'POST'
            && $request['userid'] === 'testuser'
            && $request['password'] === 'testpass'
            && $request['uuid'] === '1234'
            && $request['fromdate'] === '2026-08-30'
            && $request['todate'] === '2026-09-01'
            && $request['output'] === 'json'
            && $request->hasHeader('apikey', 'test-api-key');
    });
})->with([
    'just before midnight' => '2026-08-31 23:59:59',
    'just after midnight' => '2026-08-31 00:00:01',
    'date object' => new DateTimeImmutable('2026-08-31 23:59:59'),
]);

test('status() returns the report as received', function (array $list, ?string $status, ?string $cause) {
    Http::fake([
        '*' => Http::response(['response' => ['status' => 'success', 'report_statusList' => $list]], 200),
    ]);

    $response = (new Hostpinnacle())->reports()->status('1234', '2026-08-31');

    expect($response->json('response.report_statusList.0.status.Status'))->toBe($status)
        ->and($response->json('response.report_statusList.0.status.Cause'))->toBe($cause);
})->with([
    'delivered' => [[['status' => ['Status' => 'DELIVERED', 'Cause' => 'SUCCESS']]], 'DELIVERED', 'SUCCESS'],
    'failed' => [[['status' => ['Status' => 'FAILED', 'Cause' => 'Unknown User']]], 'FAILED', 'Unknown User'],
    'pending' => [[['status' => ['Status' => 'PENDING', 'Cause' => '']]], 'PENDING', ''],
    'no report yet' => [[], null, null],
]);

test('status() uses the credentials of the given account', function () {
    Http::fake(['*' => Http::response([], 200)]);

    HostpinnacleFacade::for(new HostpinnacleAccount([
        'api_key' => 'account-key',
        'sender_id' => 'SENDER',
        'username' => 'account-user',
        'password' => 'account-pass',
        'base_url' => 'https://account-api.test',
    ]))->reports()->status('1234', '2026-08-31');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://account-api.test/reports/status'
            && $request['userid'] === 'account-user'
            && $request->hasHeader('apikey', 'account-key');
    });
});

test('status() throws IsNullException when transactionId or sentAt missing', function ($transactionId, $sentAt) {
    (new Hostpinnacle())->reports()->status($transactionId, $sentAt);
})->with([
    [null, '2026-08-31'],
    ['', '2026-08-31'],
    ['1234', null],
])->throws(IsNullException::class, 'transactionId and sentAt must not be null');
