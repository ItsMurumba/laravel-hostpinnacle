<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Itsmurumba\Hostpinnacle\Exceptions\IsNullException;
use Itsmurumba\Hostpinnacle\Hostpinnacle;
use Itsmurumba\Hostpinnacle\SendResult;

beforeEach(function () {
    hostpinnacle_set_config();
});

function attemptQuickSms(): SendResult
{
    return SendResult::attempt(function () {
        return (new Hostpinnacle())->sendQuickSMS(['mobile' => '254700000000', 'msg' => 'Hi']);
    });
}

function sendOutcome(SendResult $result): string
{
    return implode(',', array_keys(array_filter([
        'accepted' => $result->accepted(),
        'refused' => $result->refused(),
        'unknown' => $result->unknown(),
    ])));
}

test('a reply is turned into one clear outcome', function ($body, int $httpStatus, string $outcome, ?string $transactionId, ?string $reason) {
    Http::fake(['*' => Http::response($body, $httpStatus)]);

    $result = attemptQuickSms();

    expect(sendOutcome($result))->toBe($outcome)
        ->and($result->transactionId())->toBe($transactionId)
        ->and($result->reason())->toBe($reason);
    Http::assertSentCount(1);
})->with([
    'success' => [['status' => 'success', 'transactionId' => 1234, 'reason' => 'success'], 200, 'accepted', '1234', 'success'],
    'http 200 with a refusal' => [['status' => 'error', 'reason' => 'Insufficient credit'], 200, 'refused', null, 'Insufficient credit'],
    'http 401 with a refusal' => [['status' => 'error', 'reason' => 'Invalid login'], 401, 'refused', null, 'Invalid login'],
    'http 500' => ['Server Error', 500, 'unknown', null, null],
    'http 500 with an error body' => [['status' => 'error', 'reason' => 'Try later'], 500, 'unknown', null, 'Try later'],
    'http 500 with a success body' => [['status' => 'success', 'transactionId' => '1234'], 500, 'unknown', '1234', null],
    'empty body' => ['', 200, 'unknown', null, null],
    'unreadable body' => ['<html>', 200, 'unknown', null, null],
    'json that is not an object' => ['"success"', 200, 'unknown', null, null],
    'no status' => [['transactionId' => '1234'], 200, 'unknown', '1234', null],
    'a status we do not know' => [['status' => 'queued'], 200, 'unknown', null, null],
]);

test('a timeout is unknown and nothing is sent again', function () {
    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;
        throw new ConnectionException('Operation timed out');
    });

    $result = attemptQuickSms();

    expect(sendOutcome($result))->toBe('unknown')
        ->and($result->transactionId())->toBeNull()
        ->and($result->reason())->toBe('Operation timed out')
        ->and($calls)->toBe(1);
});

test('the send methods still return the response and still throw on a timeout', function () {
    Http::fake(['*' => Http::response(['status' => 'error'], 200)]);
    $response = (new Hostpinnacle())->sendQuickSMS(['mobile' => '254700000000', 'msg' => 'Hi']);

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->successful())->toBeTrue()
        ->and(SendResult::fromResponse($response)->refused())->toBeTrue();

    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake(function () {
        throw new ConnectionException('Operation timed out');
    });

    expect(fn () => (new Hostpinnacle())->sendQuickSMS(['mobile' => '254700000000', 'msg' => 'Hi']))
        ->toThrow(ConnectionException::class);
});

test('attempt() does not hide a mistake in the call', function () {
    SendResult::attempt(fn () => (new Hostpinnacle())->sendQuickSMS([]));
})->throws(IsNullException::class);
