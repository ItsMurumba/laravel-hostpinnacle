<?php

namespace Itsmurumba\Hostpinnacle;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/**
 * Read-only outcome of a send: accepted, refused or unknown. Exactly one of the three is true.
 *
 * Unknown means Hostpinnacle may have accepted the message, so sending it again could deliver
 * and charge for it twice.
 */
class SendResult
{
    private function __construct(
        private ?bool $accepted,
        private ?string $transactionId = null,
        private ?string $reason = null
    ) {}

    /**
     * Call a send method once and return its outcome. A timeout or lost connection is unknown.
     *
     * @param  callable(): Response  $send
     * @return self
     */
    public static function attempt(callable $send): self
    {
        try {
            return self::fromResponse($send());
        } catch (ConnectionException $e) {
            return new self(null, null, $e->getMessage());
        }
    }

    /**
     * Read the outcome from the response of any send method.
     */
    public static function fromResponse(Response $response): self
    {
        $body = $response->json();
        $body = is_array($body) ? array_filter($body, 'is_scalar') : [];
        $status = strtolower((string) ($body['status'] ?? ''));

        $accepted = null;
        if ($status === 'success' && $response->successful()) {
            $accepted = true;
        } elseif (in_array($status, ['error', 'fail', 'failed'], true) && ! $response->serverError()) {
            $accepted = false;
        }

        return new self(
            $accepted,
            isset($body['transactionId']) ? (string) $body['transactionId'] : null,
            isset($body['reason']) ? (string) $body['reason'] : null
        );
    }

    /** Hostpinnacle accepted the message. It may not have reached the phone yet. */
    public function accepted(): bool
    {
        return $this->accepted === true;
    }

    /** Hostpinnacle refused the message; see reason(). */
    public function refused(): bool
    {
        return $this->accepted === false;
    }

    /** No clear answer: a timeout, a server error, or an empty or unreadable reply. */
    public function unknown(): bool
    {
        return $this->accepted === null;
    }

    /** Get the transaction ID (null if none was given). */
    public function transactionId(): ?string
    {
        return $this->transactionId;
    }

    /** Get the reason from Hostpinnacle, or the connection error (null if none was given). */
    public function reason(): ?string
    {
        return $this->reason;
    }
}
