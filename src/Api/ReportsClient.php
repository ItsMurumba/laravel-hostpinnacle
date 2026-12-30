<?php

namespace Itsmurumba\Hostpinnacle\Api;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Itsmurumba\Hostpinnacle\Exceptions\IsNullException;

/**
 * Reports domain: find out what happened to an SMS after Hostpinnacle accepted it.
 */
class ReportsClient extends BaseApiClient
{
    /**
     * Read the delivery status of a sent message.
     *
     * Asks for the day before to the day after $sentAt, so a message sent close to midnight is
     * found even when the app and Hostpinnacle use different timezones.
     *
     * @param  string  $transactionId  The transactionId from the send response
     * @param  DateTimeInterface|string  $sentAt  When the message was sent
     * @return \Illuminate\Http\Client\Response
     * @throws IsNullException
     */
    public function status($transactionId, $sentAt)
    {
        if (blank($transactionId) || blank($sentAt)) {
            throw new IsNullException('transactionId and sentAt must not be null');
        }

        return $this->post('/reports/status', [
            'uuid' => $transactionId,
            'fromdate' => Carbon::parse($sentAt)->subDay()->format('Y-m-d'),
            'todate' => Carbon::parse($sentAt)->addDay()->format('Y-m-d'),
        ]);
    }
}
