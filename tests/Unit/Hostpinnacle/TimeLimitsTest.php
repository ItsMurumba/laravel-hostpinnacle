<?php

use Illuminate\Support\Facades\Http;
use Itsmurumba\Hostpinnacle\Hostpinnacle;

beforeEach(function () {
    hostpinnacle_set_config();
});

dataset('requests', [
    'sendQuickSMS' => [fn () => (new Hostpinnacle())->sendQuickSMS(['mobile' => '254700000000', 'msg' => 'Hi'])],
    'sendQuickScheduledSMS' => [fn () => (new Hostpinnacle())->sendQuickScheduledSMS(['mobile' => '254700000000', 'msg' => 'Hi', 'scheduledTime' => '2026-08-31 10:00'])],
    'sendGroupSMS' => [fn () => (new Hostpinnacle())->sendGroupSMS(['groupIds' => '1', 'msg' => 'Hi'])],
    'sendGroupScheduledSMS' => [fn () => (new Hostpinnacle())->sendGroupScheduledSMS(['groupIds' => '1', 'msg' => 'Hi', 'scheduledTime' => '2026-08-31 10:00'])],
    'sendMobileOnlyFileSMS' => [fn () => (new Hostpinnacle())->sendMobileOnlyFileSMS(['file' => hostpinnacle_mock_file(), 'msg' => 'Hi'])],
    'sendMobileOnlyFileScheduledSMS' => [fn () => (new Hostpinnacle())->sendMobileOnlyFileScheduledSMS(['file' => hostpinnacle_mock_file(), 'msg' => 'Hi', 'scheduledTime' => '2026-08-31 10:00'])],
    'sendMobileAndMessageFileSMS' => [fn () => (new Hostpinnacle())->sendMobileAndMessageFileSMS(['file' => hostpinnacle_mock_file()])],
    'sendMobileAndMessageFileScheduledSMS' => [fn () => (new Hostpinnacle())->sendMobileAndMessageFileScheduledSMS(['file' => hostpinnacle_mock_file(), 'scheduledTime' => '2026-08-31 10:00'])],
    'api client post' => [fn () => (new Hostpinnacle())->apiKeys()->create()],
    'api client get' => [fn () => (new Hostpinnacle())->apiKeys()->read()],
]);

/** Make the request and return the [connect, total] limits it was sent with. */
function limitsUsedBy(callable $request): array
{
    $limits = [];
    Http::fake(function ($sent, array $options) use (&$limits) {
        $limits = [$options['connect_timeout'], $options['timeout']];

        return Http::response(['status' => 'success']);
    });
    $request();

    return $limits;
}

test('the configured time limits are used', function (callable $request) {
    config()->set('hostpinnacle.timeout', 7);
    config()->set('hostpinnacle.connectTimeout', 3);

    expect(limitsUsedBy($request))->toBe([3, 7]);
})->with('requests');

test('an older published config without the limits still gets the defaults', function (callable $request) {
    $config = config('hostpinnacle');
    unset($config['timeout'], $config['connectTimeout']);
    config()->set('hostpinnacle', $config);

    expect(limitsUsedBy($request))->toBe([10, 30]);
})->with('requests');
